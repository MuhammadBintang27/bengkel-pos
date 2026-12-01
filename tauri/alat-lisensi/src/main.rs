// Alat penjual. Kunci rahasia disimpan di luar repo: %USERPROFILE%\.bengkel-lisensi (ubah dengan BENGKEL_LISENSI_DIR).
//   cargo run --release -- buat-kunci
//   cargo run --release -- buat "Bengkel Maju Jaya" 7F3A-91C2-4B8E-0D11 [--berlaku-sampai 2027-12-31] [--update-sampai 2027-12-31]

#[path = "../../src-tauri/src/lisensi.rs"]
mod lisensi;

use std::{fs, io::Write, path::PathBuf};

use ed25519_dalek::SigningKey;

fn folder() -> Result<PathBuf, String> {
    std::env::var_os("BENGKEL_LISENSI_DIR")
        .map(PathBuf::from)
        .or_else(|| std::env::var_os("USERPROFILE").map(|u| PathBuf::from(u).join(".bengkel-lisensi")))
        .ok_or_else(|| "USERPROFILE tidak ditemukan".into())
}

fn hex(b: &[u8]) -> String {
    b.iter().map(|x| format!("{x:02x}")).collect()
}

fn rahasia() -> Result<[u8; 32], String> {
    let f = folder()?.join("rahasia.key");
    let t = fs::read_to_string(&f).map_err(|_| format!("Kunci rahasia belum ada ({}). Jalankan: buat-kunci", f.display()))?;
    let t = t.trim();
    let b: Vec<u8> = (0..t.len()).step_by(2).filter_map(|i| u8::from_str_radix(t.get(i..i + 2)?, 16).ok()).collect();
    b.try_into().map_err(|_| "Isi kunci rahasia rusak.".into())
}

fn buat_kunci() -> Result<(), String> {
    let dir = folder()?;
    let f = dir.join("rahasia.key");
    let publik = PathBuf::from(env!("CARGO_MANIFEST_DIR")).join("../src-tauri/lisensi.pub");
    let kunci = if f.exists() {
        println!("Kunci rahasia sudah ada, tidak diganti.");
        rahasia()?
    } else {
        let mut k = [0u8; 32];
        getrandom::getrandom(&mut k).map_err(|e| e.to_string())?;
        fs::create_dir_all(&dir).map_err(|e| e.to_string())?;
        fs::write(&f, hex(&k)).map_err(|e| e.to_string())?;
        k
    };
    fs::write(&publik, hex(SigningKey::from_bytes(&kunci).verifying_key().as_bytes())).map_err(|e| e.to_string())?;
    println!("Kunci rahasia : {}", f.display());
    println!("Kunci publik  : {} (ikut di-commit, lalu build ulang installer)", publik.display());
    println!("PENTING: salin rahasia.key ke tempat aman. Hilang = tidak bisa membuat lisensi lagi. Bocor = orang lain bisa.");
    Ok(())
}

fn buat(a: &[String]) -> Result<(), String> {
    let (bengkel, perangkat) = match a {
        [b, p, ..] if !b.trim().is_empty() => (b.trim().to_string(), p.trim().to_uppercase()),
        _ => return Err("Pakai: buat \"Nama Bengkel\" KODE-PERANGKAT [--berlaku-sampai YYYY-MM-DD] [--update-sampai YYYY-MM-DD]".into()),
    };
    if perangkat.len() != 19 || !perangkat.chars().all(|c| c.is_ascii_hexdigit() || c == '-') {
        return Err("Kode perangkat harus berbentuk XXXX-XXXX-XXXX-XXXX.".into());
    }
    let mut l = lisensi::Lisensi { bengkel, perangkat, berlaku_sampai: None, update_sampai: None, dibuat: chrono::Local::now().date_naive() };
    for p in a[2..].chunks(2) {
        let tanggal = p.get(1).and_then(|t| t.parse().ok()).ok_or_else(|| format!("Tanggal untuk {} harus YYYY-MM-DD", p[0]))?;
        match p[0].as_str() {
            "--berlaku-sampai" => l.berlaku_sampai = Some(tanggal),
            "--update-sampai" => l.update_sampai = Some(tanggal),
            lain => return Err(format!("Pilihan tidak dikenal: {lain}")),
        }
    }
    let kode = lisensi::tandatangani(&l, &rahasia()?);
    // catatan penjualan, untuk memeriksa permintaan ganti perangkat
    let catatan = folder()?.join("daftar-lisensi.jsonl");
    let mut f = fs::OpenOptions::new().create(true).append(true).open(&catatan).map_err(|e| e.to_string())?;
    writeln!(f, "{}", serde_json::to_string(&l).map_err(|e| e.to_string())?).map_err(|e| e.to_string())?;
    println!("Kirim kode ini ke klien:\n\n{kode}\n\nTercatat di {}", catatan.display());
    Ok(())
}

fn main() {
    let a: Vec<String> = std::env::args().skip(1).collect();
    let hasil = match a.first().map(String::as_str) {
        Some("buat-kunci") => buat_kunci(),
        Some("buat") => buat(&a[1..]),
        _ => Err("Perintah: buat-kunci | buat \"Nama Bengkel\" KODE-PERANGKAT".into()),
    };
    if let Err(e) = hasil {
        eprintln!("{e}");
        std::process::exit(1);
    }
}
