use std::sync::Mutex;

use tauri::menu::{MenuBuilder, MenuItemBuilder, SubmenuBuilder};
use tauri::webview::NewWindowResponse;
use tauri::{Manager, Url, WebviewWindowBuilder};
use tauri_plugin_opener::OpenerExt;

const CHANGE_SERVER: &str = "change-server";

/// URL of the bundled start page, remembered at setup so the menu can return to it.
struct StartPage(Mutex<Option<Url>>);

/// Origin of the server the window shows; set by the first remote page, cleared on the start page.
struct ServerOrigin(Mutex<Option<String>>);

/// Pages of the app itself (start page, `tauri://`, `http://tauri.localhost`) and non-web URLs stay in the window.
fn is_local(url: &Url) -> bool {
    matches!(url.scheme(), "tauri" | "about" | "data" | "blob")
        || url.host_str() == Some("tauri.localhost")
}

/// True when the window may show `url`. Everything on another origin than the server goes to the system
/// browser, so the remote page needs no capability for it (and cannot open other sites inside the shell).
fn allow_navigation(origin: &ServerOrigin, url: &Url) -> bool {
    let mut current = origin.0.lock().unwrap();
    if is_local(url) {
        *current = None;
        return true;
    }
    let target = url.origin().ascii_serialization();
    match current.as_deref() {
        None => {
            *current = Some(target);
            true
        }
        Some(server) => server == target,
    }
}

pub fn run() {
    tauri::Builder::default()
        .plugin(tauri_plugin_notification::init())
        .plugin(tauri_plugin_opener::init())
        .manage(StartPage(Mutex::new(None)))
        .manage(ServerOrigin(Mutex::new(None)))
        .setup(|app| {
            // Built here, not from tauri.conf.json, because only a builder takes the navigation handlers
            let config = app.config().app.windows[0].clone();
            let nav_handle = app.handle().clone();
            let new_window_handle = app.handle().clone();
            let window = WebviewWindowBuilder::from_config(app.handle(), &config)?
                .on_navigation(move |url| {
                    if allow_navigation(&nav_handle.state::<ServerOrigin>(), url) {
                        return true;
                    }
                    let _ = nav_handle.opener().open_url(url.as_str(), None::<&str>);
                    false
                })
                .on_new_window(move |url, _features| {
                    if is_local(&url) {
                        return NewWindowResponse::Deny;
                    }
                    // target=_blank and window.open: always the system browser
                    let _ = new_window_handle.opener().open_url(url.as_str(), None::<&str>);
                    NewWindowResponse::Deny
                })
                .build()?;
            if let Ok(url) = window.url() {
                *app.state::<StartPage>().0.lock().unwrap() = Some(url);
            }

            let change = MenuItemBuilder::with_id(CHANGE_SERVER, "Change server…")
                .accelerator("CmdOrCtrl+Shift+S")
                .build(app)?;
            let server = SubmenuBuilder::new(app, "Server")
                .item(&change)
                .separator()
                .quit()
                .build()?;
            // Without these items macOS sends no Cmd+C/V/X/A/Z to the web view
            let edit = SubmenuBuilder::new(app, "Edit")
                .undo()
                .redo()
                .separator()
                .cut()
                .copy()
                .paste()
                .select_all()
                .build()?;
            let menu = MenuBuilder::new(app).item(&server).item(&edit).build()?;
            app.set_menu(menu)?;
            Ok(())
        })
        .on_menu_event(|app, event| {
            if event.id() != CHANGE_SERVER {
                return;
            }
            let start = app.state::<StartPage>().0.lock().unwrap().clone();
            if let (Some(mut url), Some(window)) = (start, app.get_webview_window("main")) {
                url.set_query(Some("change=1"));
                let _ = window.navigate(url);
            }
        })
        .run(tauri::generate_context!())
        .expect("error while running News Aggregator");
}
