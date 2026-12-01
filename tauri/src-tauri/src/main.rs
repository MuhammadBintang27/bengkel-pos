#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

use std::{
    path::PathBuf,
    sync::{Arc, Mutex},
    thread,
    time::Duration,
};

use serde::Serialize;
use tauri::{
    menu::{Menu, MenuItem},
    tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent},
    AppHandle, Manager, State, WebviewUrl, WebviewWindowBuilder, WindowEvent,
};
use tauri_plugin_autostart::{MacosLauncher, ManagerExt};
use tauri_plugin_dialog::{DialogExt, MessageDialogButtons, MessageDialogKind};

mod lisensi;
mod mesin;
use mesin::Mesin;

#[derive(Serialize, Clone, Default)]
struct Status {
    tahap: String, // "baru" (belum disiapkan), "proses", "siap", "galat"
    pesan: String,
}

struct Bersama {
    mesin: Mutex<Option<Mesin>>, // satu operasi (menyalakan, backup, pulihkan) pada satu waktu
    status: Mutex<Status>,       // dipisah supaya layar tetap bisa membaca status selama operasi lama
    data: PathBuf,
    res: PathBuf,
}

type Bagi = Arc<Bersama>;

impl Bersama {
    fn status(&self, tahap: &str, pesan: impl Into<String>) {
        *self.status.lock().unwrap() = Status { tahap: tahap.into(), pesan: pesan.into() };
    }

    fn dengan<T>(&self, f: impl FnOnce(&mut Mesin) -> Result<T, String>) -> Result<T, String> {
        let mut kunci = self.mesin.lock().map_err(|_| "Aplikasi perlu dibuka ulang.".to_string())?;
        if kunci.is_none() {
            *kunci = Some(Mesin::buka(&self.res, &self.data)?);
        }
        f(kunci.as_mut().unwrap())
    }

    fn nyalakan(&self, jenis: Option<&str>) {
        self.status("proses", if jenis.is_some() { "Menyiapkan database, bisa beberapa menit..." } else { "Menyalakan server..." });
        let hasil = self.dengan(|m| {
            if !m.terpasang() && jenis.is_none() {
                return Ok(false);
            }
            m.nyalakan(jenis).map(|_| true)
        });
        match hasil {
            Ok(true) => self.status("siap", ""),
            Ok(false) => self.status("baru", ""),
            Err(e) => self.status("galat", e),
        }
    }
}

// Penjaga: menyalakan ulang proses yang mati dan membuat backup harian.
fn jaga(app: AppHandle, sh: Bagi) {
    sh.nyalakan(None);
    let siap = sh.status.lock().unwrap().tahap == "siap";
    if siap && sh.dengan(|m| m.keadaan_lisensi()).is_ok_and(|k| !k.aktif) {
        buka_lisensi(&app);
    }
    loop {
        thread::sleep(Duration::from_secs(30));
        if sh.status.lock().unwrap().tahap != "siap" {
            continue;
        }
        if let Err(e) = sh.dengan(|m| m.periksa()) {
            sh.status("galat", e);
        } else if let Err(e) = sh.dengan(|m| m.harian()) {
            // dicoba lagi di putaran berikutnya; terlihat di jendela backup
            let _ = std::fs::write(sh.data.join("log").join("backup-galat.log"), e);
        }
    }
}

// ---- perintah untuk halaman lokal ----

#[tauri::command]
fn status(sh: State<'_, Bagi>) -> Status {
    sh.status.lock().unwrap().clone()
}

#[tauri::command]
async fn mulai(sh: State<'_, Bagi>, jenis: Option<String>) -> Result<(), String> {
    if jenis.as_deref().is_some_and(|j| !["motor", "mobil", "keduanya"].contains(&j)) {
        return Err("Jenis bengkel tidak dikenal.".into());
    }
    sh.nyalakan(jenis.as_deref());
    Ok(())
}

#[derive(Serialize)]
struct InfoBackup {
    folder: String,
    daftar: Vec<String>,
    luar: String,
    luar_terakhir: String,
    luar_galat: String,
    galat: String,
}

// Dibaca langsung dari file supaya tidak menunggu operasi yang sedang berjalan.
#[tauri::command]
fn info_backup(sh: State<'_, Bagi>) -> Result<InfoBackup, String> {
    let c = mesin::baca_config(&sh.data)?;
    let folder = sh.data.join("backup");
    Ok(InfoBackup {
        daftar: mesin::daftar_backup(&folder),
        folder: folder.display().to_string(),
        luar: c.backup_luar,
        luar_terakhir: c.luar_terakhir,
        luar_galat: c.luar_galat,
        galat: std::fs::read_to_string(sh.data.join("log").join("backup-galat.log")).unwrap_or_default(),
    })
}

fn catatan_backup(m: &mut Mesin) -> Result<String, String> {
    let berkas = m.cadangkan("manual")?;
    Ok(if m.config.luar_galat.is_empty() {
        format!("Backup selesai: {}", berkas.display())
    } else {
        format!("Backup tersimpan di laptop, TETAPI salinan luar gagal: {}", m.config.luar_galat)
    })
}

#[tauri::command]
async fn backup_sekarang(sh: State<'_, Bagi>) -> Result<String, String> {
    let hasil = sh.dengan(catatan_backup)?;
    let _ = std::fs::remove_file(sh.data.join("log").join("backup-galat.log"));
    Ok(hasil)
}

#[tauri::command]
async fn pilih_folder_luar(app: AppHandle, sh: State<'_, Bagi>) -> Result<String, String> {
    let Some(f) = app.dialog().file().set_title("Pilih folder backup di flashdisk atau Google Drive").blocking_pick_folder() else {
        return Ok(String::new());
    };
    let folder = f.into_path().map_err(|e| e.to_string())?;
    if folder.starts_with(&sh.data) {
        return Err("Pilih folder di luar folder data aplikasi.".into());
    }
    sh.dengan(|m| {
        m.config.backup_luar = folder.display().to_string();
        m.config.luar_terakhir.clear();
        m.config.luar_galat.clear();
        m.simpan_config()?;
        if m.terpasang() {
            catatan_backup(m) // langsung dicoba supaya folder yang salah ketahuan sekarang
        } else {
            Ok("Folder disimpan.".into())
        }
    })
}

#[tauri::command]
async fn pulihkan(app: AppHandle, sh: State<'_, Bagi>) -> Result<String, String> {
    let Some(f) = app
        .dialog()
        .file()
        .set_title("Pilih file backup")
        .add_filter("Backup bengkel", &["gz"])
        .set_directory(sh.data.join("backup"))
        .blocking_pick_file()
    else {
        return Ok(String::new());
    };
    let berkas = f.into_path().map_err(|e| e.to_string())?;
    let nama = berkas.file_name().unwrap_or_default().to_string_lossy().into_owned();
    let setuju = app
        .dialog()
        .message(format!("Semua data sekarang akan DIGANTI dengan isi:\n{nama}\n\nTransaksi setelah backup itu dibuat akan hilang dari aplikasi."))
        .title("Pulihkan data?")
        .kind(MessageDialogKind::Warning)
        .buttons(MessageDialogButtons::OkCancelCustom("Ya, ganti data".into(), "Batal".into()))
        .blocking_show();
    if !setuju {
        return Ok(String::new());
    }
    sh.status("proses", "Memulihkan data...");
    match sh.dengan(|m| m.pulihkan(&berkas)) {
        Ok(()) => {
            sh.status("siap", "");
            muat_ulang_utama(&app);
            Ok(format!("Data dipulihkan dari {nama}."))
        }
        Err(e) => {
            // pemulihan yang gagal bisa saja sudah mengembalikan data lama: nyalakan lagi bila bisa
            sh.nyalakan(None);
            Err(e)
        }
    }
}

#[tauri::command]
fn buka_folder_backup(sh: State<'_, Bagi>) -> Result<(), String> {
    std::process::Command::new("explorer").arg(sh.data.join("backup")).spawn().map(|_| ()).map_err(|e| e.to_string())
}

#[tauri::command]
async fn buka_jendela_backup(app: AppHandle) {
    buka_backup(&app);
}

#[derive(Serialize)]
struct InfoLisensi {
    perangkat: String,
    keadaan: lisensi::Keadaan,
}

#[tauri::command]
async fn info_lisensi(sh: State<'_, Bagi>) -> Result<InfoLisensi, String> {
    sh.dengan(|m| Ok(InfoLisensi { perangkat: m.perangkat.clone(), keadaan: m.keadaan_lisensi()? }))
}

#[tauri::command]
async fn aktifkan(app: AppHandle, sh: State<'_, Bagi>, kode: String) -> Result<String, String> {
    let k = sh.dengan(|m| m.aktifkan(&kode))?;
    muat_ulang_utama(&app);
    Ok(k.pesan)
}

// ---- jendela dan tray ----

fn tampilkan_utama(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("main") {
        let _ = w.show();
        let _ = w.unminimize();
        let _ = w.set_focus();
    }
}

// Kembali ke halaman pembuka, yang meneruskan ke aplikasi begitu server siap.
fn muat_ulang_utama(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("main") {
        if let Ok(url) = "http://tauri.localhost/index.html".parse::<tauri::Url>() {
            let _ = w.navigate(url);
        }
    }
}

fn buka_lisensi(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("lisensi") {
        let _ = w.show();
        let _ = w.set_focus();
        return;
    }
    let _ = WebviewWindowBuilder::new(app, "lisensi", WebviewUrl::App("lisensi.html".into()))
        .title("Lisensi")
        .inner_size(560.0, 600.0)
        .build();
}

fn buka_backup(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("backup") {
        let _ = w.show();
        let _ = w.set_focus();
        return;
    }
    let _ = WebviewWindowBuilder::new(app, "backup", WebviewUrl::App("backup.html".into()))
        .title("Backup dan pulihkan")
        .inner_size(620.0, 700.0)
        .build();
}

fn pasang_tray(app: &AppHandle) -> tauri::Result<()> {
    let buka = MenuItem::with_id(app, "buka", "Buka Aplikasi Bengkel", true, None::<&str>)?;
    let backup = MenuItem::with_id(app, "backup", "Backup dan pulihkan...", true, None::<&str>)?;
    let lisensi = MenuItem::with_id(app, "lisensi", "Lisensi...", true, None::<&str>)?;
    // HP mekanik ikut berhenti, jadi tulisannya dibuat jelas
    let keluar = MenuItem::with_id(app, "keluar", "Matikan server dan keluar", true, None::<&str>)?;
    let menu = Menu::with_items(app, &[&buka, &backup, &lisensi, &keluar])?;
    TrayIconBuilder::new()
        .icon(app.default_window_icon().unwrap().clone())
        .tooltip("Aplikasi Bengkel")
        .menu(&menu)
        .on_menu_event(|app, event| match event.id.as_ref() {
            "buka" => tampilkan_utama(app),
            "backup" => buka_backup(app),
            "lisensi" => buka_lisensi(app),
            "keluar" => {
                let app = app.clone();
                // di thread sendiri supaya menu tidak macet selama backup terakhir
                thread::spawn(move || {
                    let sh = app.state::<Bagi>().inner().clone();
                    sh.status("proses", "Membuat backup terakhir lalu mematikan server...");
                    let _ = sh.dengan(|m| {
                        let hasil = if m.terpasang() { m.cadangkan("keluar").map(|_| ()) } else { Ok(()) };
                        m.matikan();
                        hasil
                    });
                    app.exit(0)
                });
            }
            _ => {}
        })
        .on_tray_icon_event(|tray, event| {
            if let TrayIconEvent::Click { button: MouseButton::Left, button_state: MouseButtonState::Up, .. } = event {
                tampilkan_utama(tray.app_handle());
            }
        })
        .build(app)?;
    Ok(())
}

// Windows memberi folder instalasi berawalan \\?\ . PHP, Apache, dan MariaDB tidak selalu membacanya, jadi dibuang.
fn tanpa_verbatim(p: PathBuf) -> PathBuf {
    match p.to_str().and_then(|s| s.strip_prefix(r"\\?\")) {
        Some(s) if !s.starts_with("UNC") => PathBuf::from(s),
        _ => p,
    }
}

fn main() {
    tauri::Builder::default()
        .plugin(tauri_plugin_single_instance::init(|app, _argv, _cwd| tampilkan_utama(app)))
        .plugin(tauri_plugin_autostart::init(MacosLauncher::LaunchAgent, Some(vec!["--sembunyi"])))
        .plugin(tauri_plugin_dialog::init())
        .invoke_handler(tauri::generate_handler![
            status,
            mulai,
            info_backup,
            backup_sekarang,
            pilih_folder_luar,
            pulihkan,
            buka_folder_backup,
            buka_jendela_backup,
            info_lisensi,
            aktifkan
        ])
        .on_window_event(|window, event| {
            // menutup jendela utama hanya menyembunyikannya, supaya HP mekanik tetap tersambung
            if let WindowEvent::CloseRequested { api, .. } = event {
                if window.label() == "main" {
                    api.prevent_close();
                    let _ = window.hide();
                }
            }
        })
        .setup(|app| {
            // Data di ProgramData, bukan AppData: tidak ikut terhapus saat uninstall.
            let data = std::env::var_os("ProgramData").map(PathBuf::from).ok_or("ProgramData tidak ditemukan")?.join("BengkelData");
            let sh: Bagi = Arc::new(Bersama {
                mesin: Mutex::new(None),
                status: Mutex::new(Status { tahap: "proses".into(), pesan: "Memulai...".into() }),
                data,
                res: tanpa_verbatim(app.path().resource_dir()?),
            });
            app.manage(sh.clone());
            // server harus hidup sendiri saat laptop dinyalakan
            if !cfg!(debug_assertions) {
                let _ = app.autolaunch().enable();
            }

            let sembunyi = std::env::args().any(|a| a == "--sembunyi");
            let versi = app.package_info().version.to_string();
            WebviewWindowBuilder::new(app, "main", WebviewUrl::App("index.html".into()))
                .title(format!("Aplikasi Bengkel {versi}"))
                .inner_size(1366.0, 820.0)
                .visible(!sembunyi)
                // nota dan slip komisi dicetak lewat jendela baru (window.open)
                .on_new_window(|_, _| tauri::webview::NewWindowResponse::Allow)
                .build()?;

            pasang_tray(app.handle())?;
            let pegangan = app.handle().clone();
            thread::spawn(move || jaga(pegangan, sh));
            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("gagal menjalankan Aplikasi Bengkel");
}
