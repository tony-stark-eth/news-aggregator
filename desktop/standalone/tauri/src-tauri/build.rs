fn main() {
    // php_respond gets its own permission, so only the shell's capability may call it
    tauri_build::try_build(
        tauri_build::Attributes::new()
            .app_manifest(tauri_build::AppManifest::new().commands(&["php_respond"])),
    )
    .expect("failed to run tauri-build");
}
