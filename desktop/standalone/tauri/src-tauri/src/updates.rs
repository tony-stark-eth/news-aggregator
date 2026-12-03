//! Updates of the desktop app (docs/todo/package-12-standalone-releases.md, step 3): on start, the app reads the
//! release manifest (`plugins.updater` in tauri.conf.json: `latest.json` on the fixed GitHub release `app-updates`),
//! asks before it installs a newer version and restarts. The manifest and the files are signed with the updater key
//! (secret `TAURI_SIGNING_PRIVATE_KEY`); the plugin refuses anything the public key does not verify. Android has no
//! Tauri updater: there the APK updates through Obtainium or a manual install.
use tauri::AppHandle;
use tauri_plugin_dialog::{DialogExt, MessageDialogButtons, MessageDialogKind};
use tauri_plugin_updater::UpdaterExt;

type Error = Box<dyn std::error::Error + Send + Sync>;

pub fn check_on_start(app: &AppHandle) {
    if !can_replace_itself() {
        crate::log_line("[updater] skipped: only the AppImage updates itself on Linux");
        return;
    }
    let app = app.clone();
    tauri::async_runtime::spawn(async move {
        // Offline, no release yet, a manifest that does not verify: the app runs on, the next start asks again
        if let Err(error) = check(&app).await {
            crate::log_line(&format!("[updater] {error}"));
        }
    });
}

/// A .deb installation belongs to the package manager (a new .deb replaces it); the AppImage replaces its own file.
fn can_replace_itself() -> bool {
    !cfg!(target_os = "linux") || std::env::var_os("APPIMAGE").is_some()
}

async fn check(app: &AppHandle) -> Result<(), Error> {
    let Some(update) = app.updater()?.check().await? else {
        crate::log_line("[updater] up to date");
        return Ok(());
    };
    crate::log_line(&format!("[updater] {} available", update.version));
    let question = format!(
        "News Aggregator {} is available (this is {}). Install it now? The app restarts afterwards; your articles \
         and settings stay.",
        update.version, update.current_version
    );
    let asking = app.clone();
    // blocking_show waits for the answer and must not run on the main thread
    let install = tauri::async_runtime::spawn_blocking(move || {
        asking
            .dialog()
            .message(question)
            .title("Update available")
            .kind(MessageDialogKind::Info)
            .buttons(MessageDialogButtons::OkCancelCustom("Install and restart".into(), "Later".into()))
            .blocking_show()
    })
    .await?;
    if !install {
        return Ok(());
    }
    update.download_and_install(|_, _| {}, || {}).await?;
    crate::log_line("[updater] installed, restarting");
    app.restart();
}
