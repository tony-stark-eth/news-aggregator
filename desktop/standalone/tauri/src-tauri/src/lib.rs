//! Standalone app: the web view shows the shell page (`desktop/standalone/web`), which runs the Symfony app as
//! PHP in WebAssembly. Everything is served on the `app` scheme. Files of the shell (`/web/`, the php-wasm
//! runtime under `/node_modules/`, the app bundle under `/build/`) come from the embedded assets; every other
//! request (pages, htmx, assets of the app, form posts) is relayed to the shell, which asks PHP and answers
//! through `php_respond`. This replaces the service worker of the browser spike, which web views do not run
//! on custom schemes.

use std::collections::HashMap;
use std::sync::atomic::{AtomicU64, Ordering};
use std::sync::Mutex;

use base64::engine::general_purpose::STANDARD as BASE64;
use base64::Engine;
use serde::{Deserialize, Serialize};
use tauri::http::{Request, Response, StatusCode};
use tauri::ipc::InvokeBody;
use tauri::{AppHandle, Emitter, Manager, UriSchemeResponder, Url, WebviewUrl, WebviewWindowBuilder};

#[cfg(desktop)]
mod updates;

const SCHEME: &str = "app";
const SHELL_PATH: &str = "/web/";
const STATIC_PREFIXES: [&str; 3] = ["/web/", "/node_modules/", "/build/"];
const RUNTIME_URL: &str = "/node_modules/@php-wasm/web-8-5/";
/// `/__proxy/https://host/path`: PHP's outgoing HTTP(S) requests that the web view's fetch() refuses (CORS)
const PROXY_PREFIX: &str = "/__proxy/";
/// php-wasm accepts a proxied response only with this header (`fetchWithCorsProxy`)
const PROXY_MARKER: &str = "X-Playground-Cors-Proxy";
/// Request headers the proxy does not pass on: the web view's own, and those reqwest sets itself
const PROXY_DROPPED: [&str; 10] =
    ["host", "origin", "referer", "cookie", "connection", "content-length", "accept-encoding", "sec-fetch-mode", "sec-fetch-site", "sec-fetch-dest"];

/// Requests waiting for the shell's answer.
#[derive(Default)]
struct Pending {
    next: AtomicU64,
    responders: Mutex<HashMap<u64, UriSchemeResponder>>,
}

#[derive(Serialize, Clone)]
struct PhpRequest {
    id: u64,
    url: String,
    method: String,
    headers: HashMap<String, String>,
    /// Base64, absent for requests without a body
    body: Option<String>,
}

#[derive(Deserialize)]
struct PhpMeta {
    id: u64,
    status: u16,
    headers: HashMap<String, Vec<String>>,
}

fn started() -> &'static std::time::Instant {
    static STARTED: std::sync::OnceLock<std::time::Instant> = std::sync::OnceLock::new();
    STARTED.get_or_init(std::time::Instant::now)
}

/// Origin of the app scheme as the platform's web view sees it.
fn app_origin() -> &'static str {
    if cfg!(any(windows, target_os = "android")) {
        "http://app.localhost"
    } else {
        "app://localhost"
    }
}

fn plain(status: StatusCode, text: &str) -> Response<Vec<u8>> {
    Response::builder()
        .status(status)
        .header("Content-Type", "text/plain; charset=utf-8")
        .body(text.as_bytes().to_vec())
        .unwrap()
}

fn serve_static(app: &AppHandle, path: &str) -> Response<Vec<u8>> {
    // scripts/stage-tauri.sh keeps the runtime out of a node_modules folder, which the Tauri CLI refuses to bundle
    let path = match path.strip_prefix(RUNTIME_URL) {
        Some(rest) => format!("/php-wasm/{rest}"),
        None => path.to_string(),
    };
    let file = if path.ends_with('/') { format!("{path}index.html") } else { path };
    match app.asset_resolver().get(file.clone()) {
        Some(asset) => {
            let mime = if file.ends_with(".wasm") { "application/wasm".to_string() } else { asset.mime_type };
            Response::builder()
                .header("Content-Type", mime)
                .header("Access-Control-Allow-Origin", "*")
                .body(asset.bytes)
                .unwrap()
        }
        None => plain(StatusCode::NOT_FOUND, "Not found"),
    }
}

/// Spike measurement (tauri/xvfb-inner.sh, tauri/emulator-inner.sh): stderr with `STANDALONE_LOG` on the desktop,
/// logcat (tag `standalone`) on Android, where an app has no environment of its own and stderr goes nowhere.
#[cfg(target_os = "android")]
fn log_line(line: &str) {
    #[link(name = "log")]
    extern "C" {
        fn __android_log_write(priority: i32, tag: *const std::ffi::c_char, text: *const std::ffi::c_char) -> i32;
    }
    if let Ok(text) = std::ffi::CString::new(line) {
        // 4 = ANDROID_LOG_INFO
        unsafe { __android_log_write(4, c"standalone".as_ptr(), text.as_ptr()) };
    }
}

#[cfg(not(target_os = "android"))]
fn log_line(line: &str) {
    if std::env::var_os("STANDALONE_LOG").is_some() {
        eprintln!("{line}");
    }
}

fn http_client() -> &'static reqwest::Client {
    static CLIENT: std::sync::OnceLock<reqwest::Client> = std::sync::OnceLock::new();
    CLIENT.get_or_init(|| {
        let builder = reqwest::Client::builder()
            .timeout(std::time::Duration::from_secs(30))
            // php-wasm follows redirects itself and must see them
            .redirect(reqwest::redirect::Policy::none());
        // The platform verifier needs a JNI handle and its Kotlin classes on Android; the Mozilla roots need neither
        #[cfg(target_os = "android")]
        let builder = builder.tls_certs_only(
            webpki_root_certs::TLS_SERVER_ROOT_CERTS.iter().filter_map(|der| reqwest::Certificate::from_der(der).ok()),
        );
        builder.build().expect("HTTP client")
    })
}

/// Forwards one request of PHP to the internet. Only http(s) targets; the answer keeps status, headers and body.
async fn proxy(target: String, request: Request<Vec<u8>>) -> Response<Vec<u8>> {
    let Ok(url) = reqwest::Url::parse(&target) else {
        return plain(StatusCode::BAD_REQUEST, "Invalid proxy target");
    };
    if !matches!(url.scheme(), "http" | "https") {
        return plain(StatusCode::BAD_REQUEST, "Only http and https");
    }
    let mut outgoing = http_client().request(request.method().clone(), url);
    for (name, value) in request.headers() {
        if !PROXY_DROPPED.contains(&name.as_str()) {
            outgoing = outgoing.header(name, value);
        }
    }
    if !request.body().is_empty() {
        outgoing = outgoing.body(request.body().clone());
    }
    let answer = match outgoing.send().await {
        Ok(answer) => answer,
        Err(error) => return plain(StatusCode::BAD_GATEWAY, &format!("Proxy request failed: {error}")),
    };
    let mut response = Response::builder().status(answer.status().as_u16());
    for (name, value) in answer.headers() {
        // The body arrives decoded and whole; the web view must not decode or frame it again
        if !matches!(name.as_str(), "content-encoding" | "content-length" | "transfer-encoding" | "connection") {
            response = response.header(name, value);
        }
    }
    let body = answer.bytes().await.map(|bytes| bytes.to_vec()).unwrap_or_default();
    response
        .header(PROXY_MARKER, "true")
        .header("Access-Control-Allow-Origin", "*")
        .header("Access-Control-Expose-Headers", "*")
        .body(body)
        .unwrap()
}

fn handle(app: &AppHandle, request: Request<Vec<u8>>, responder: UriSchemeResponder) {
    let path = request.uri().path().to_string();
    if let Some(rest) = path.strip_prefix(PROXY_PREFIX) {
        let target = match request.uri().query() {
            Some(query) => format!("{rest}?{query}"),
            None => rest.to_string(),
        };
        log_line(&format!("[proxy] {} ms {} {}", started().elapsed().as_millis(), request.method(), target));
        tauri::async_runtime::spawn(async move {
            let began = std::time::Instant::now();
            let response = proxy(target.clone(), request).await;
            log_line(&format!("[proxied] {} in {} ms {}", response.status().as_u16(), began.elapsed().as_millis(), target));
            responder.respond(response)
        });
        return;
    }
    if STATIC_PREFIXES.iter().any(|prefix| path.starts_with(prefix)) {
        responder.respond(serve_static(app, &path));
        return;
    }
    // The app's own service worker (public/sw.js) must not sit between the web view and this handler
    if path == "/sw.js" {
        responder.respond(plain(StatusCode::NOT_FOUND, "Not found"));
        return;
    }
    // No Mercure hub without a server; 204 tells EventSource not to reconnect
    if path == "/.well-known/mercure" {
        responder.respond(Response::builder().status(StatusCode::NO_CONTENT).body(Vec::new()).unwrap());
        return;
    }

    let pending = app.state::<Pending>();
    let id = pending.next.fetch_add(1, Ordering::Relaxed);
    let url = match request.uri().query() {
        Some(query) => format!("{path}?{query}"),
        None => path,
    };
    let headers = request
        .headers()
        .iter()
        .filter_map(|(name, value)| Some((name.to_string(), value.to_str().ok()?.to_string())))
        .collect();
    // Spike measurement (tauri/xvfb-inner.sh): when each request reaches the relay, in ms since the app started
    log_line(&format!("[relay] {} ms {} {}", started().elapsed().as_millis(), request.method(), url));
    let body = (!request.body().is_empty()).then(|| BASE64.encode(request.body()));
    let message = PhpRequest { id, url, method: request.method().to_string(), headers, body };

    pending.responders.lock().unwrap().insert(id, responder);
    if app.emit_to("main", "php-request", message).is_err() {
        if let Some(responder) = pending.responders.lock().unwrap().remove(&id) {
            responder.respond(plain(StatusCode::BAD_GATEWAY, "The shell is not running"));
        }
    }
}

/// Answer of the shell to one bridged request: metadata as base64 JSON in `x-php-meta`, the body raw.
#[tauri::command]
fn php_respond(request: tauri::ipc::Request<'_>, pending: tauri::State<'_, Pending>) -> Result<(), String> {
    let meta = request
        .headers()
        .get("x-php-meta")
        .and_then(|value| value.to_str().ok())
        .ok_or("missing x-php-meta")?;
    let meta: PhpMeta = serde_json::from_slice(&BASE64.decode(meta).map_err(|e| e.to_string())?)
        .map_err(|e| e.to_string())?;
    let body = match request.body() {
        InvokeBody::Raw(bytes) => bytes.clone(),
        // Android has no raw IPC body (the web view hides request bodies from Tauri's ipc scheme too), so the
        // bytes arrive through postMessage as a JSON array of numbers
        InvokeBody::Json(serde_json::Value::Array(items)) => items
            .iter()
            .map(|item| item.as_u64().and_then(|n| u8::try_from(n).ok()).ok_or("body is not a byte array"))
            .collect::<Result<Vec<u8>, _>>()?,
        InvokeBody::Json(_) => Vec::new(),
    };
    let responder = pending.responders.lock().unwrap().remove(&meta.id).ok_or("unknown request id")?;
    let mut response = Response::builder().status(meta.status);
    for (name, values) in &meta.headers {
        for value in values {
            response = response.header(name.as_str(), value.as_str());
        }
    }
    responder.respond(response.body(body).map_err(|e| e.to_string())?);
    Ok(())
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    started();
    let builder = tauri::Builder::default();
    #[cfg(desktop)]
    let builder = builder.plugin(tauri_plugin_updater::Builder::new().build()).plugin(tauri_plugin_dialog::init());
    builder
        .manage(Pending::default())
        .register_asynchronous_uri_scheme_protocol(SCHEME, |ctx, request, responder| {
            handle(ctx.app_handle(), request, responder);
        })
        .invoke_handler(tauri::generate_handler![php_respond])
        .setup(|app| {
            let start: Url = format!("{}{SHELL_PATH}", app_origin()).parse()?;
            let builder = WebviewWindowBuilder::new(app, "main", WebviewUrl::CustomProtocol(start));
            #[cfg(desktop)]
            let builder = {
                let config = app.config().app.windows[0].clone();
                builder
                    .title(config.title)
                    .inner_size(config.width, config.height)
                    .min_inner_size(config.min_width.unwrap_or(400.0), config.min_height.unwrap_or(600.0))
            };
            builder.build()?;
            #[cfg(desktop)]
            updates::check_on_start(app.handle());
            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("error while running News Aggregator Standalone");
}
