use std::sync::Mutex;

use tauri::menu::{MenuBuilder, MenuItemBuilder, SubmenuBuilder};
use tauri::{Manager, Url};

const CHANGE_SERVER: &str = "change-server";

/// URL of the bundled start page, remembered at setup so the menu can return to it.
struct StartPage(Mutex<Option<Url>>);

pub fn run() {
    tauri::Builder::default()
        .manage(StartPage(Mutex::new(None)))
        .setup(|app| {
            let window = app
                .get_webview_window("main")
                .expect("main window is defined in tauri.conf.json");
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
