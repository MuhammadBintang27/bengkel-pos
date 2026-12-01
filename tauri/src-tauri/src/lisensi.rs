// Lisensi paket desktop: data ditandatangani Ed25519 oleh penjual dan terikat ke satu perangkat. Aplikasi hanya memegang
// kunci publik, jadi bisa memeriksa tetapi tidak bisa membuat. File ini juga dipakai alat-lisensi (milik penjual).

use base64::{engine::general_purpose::URL_SAFE_NO_PAD as B64, Engine};
use chrono::{Duration, NaiveDate};
use ed25519_dalek::{Signature, Signer, SigningKey, VerifyingKey};
use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};

pub const HARI_COBA: i64 = 14;
pub const HARI_TENGGANG: i64 = 7; // data lama dipulihkan di perangkat baru: waktu untuk meminta lisensi baru

#[derive(Serialize, Deserialize, Clone, Debug, PartialEq)]
pub struct Lisensi {
    pub bengkel: String,
    pub perangkat: String,
    #[serde(default)]
    pub berlaku_sampai: Option<NaiveDate>, // kosong = selamanya
    #[serde(default)]
    pub update_sampai: Option<NaiveDate>, // versi aplikasi yang dibuat setelah tanggal ini tidak tercakup
    pub dibuat: NaiveDate,
}

#[derive(Serialize, Clone, Debug, PartialEq)]
pub struct Keadaan {
    pub terkunci: bool,
    pub aktif: bool, // lisensi sah terpasang
    pub pesan: String,
}

#[allow(dead_code)] // dipakai alat-lisensi
pub fn tandatangani(l: &Lisensi, rahasia: &[u8; 32]) -> String {
    let isi = serde_json::to_vec(l).expect("lisensi selalu bisa diubah ke JSON");
    let tanda = SigningKey::from_bytes(rahasia).sign(&isi);
    format!("{}.{}", B64.encode(&isi), B64.encode(tanda.to_bytes()))
}

pub fn periksa(teks: &str, publik: &[u8; 32], perangkat: &str, hari_ini: NaiveDate, tanggal_build: NaiveDate) -> Result<Lisensi, String> {
    const PALSU: &str = "Kode lisensi tidak sah. Salin seluruhnya, tanpa ada yang terpotong.";
    // pesan chat sering menambah spasi atau baris baru di tengah kode
    let bersih: String = teks.split_whitespace().collect();
    let (isi, tanda) = bersih.split_once('.').ok_or(PALSU)?;
    let isi = B64.decode(isi).map_err(|_| PALSU)?;
    let tanda = B64.decode(tanda).ok().and_then(|t| Signature::from_slice(&t).ok()).ok_or(PALSU)?;
    VerifyingKey::from_bytes(publik).and_then(|k| k.verify_strict(&isi, &tanda)).map_err(|_| PALSU)?;
    let l: Lisensi = serde_json::from_slice(&isi).map_err(|_| PALSU)?;

    if l.perangkat != perangkat {
        return Err(format!("Lisensi ini untuk perangkat lain ({}).", l.perangkat));
    }
    if l.berlaku_sampai.is_some_and(|t| hari_ini > t) {
        return Err(format!("Lisensi berakhir {}.", l.berlaku_sampai.unwrap().format("%d-%m-%Y")));
    }
    if l.update_sampai.is_some_and(|t| tanggal_build > t) {
        return Err(format!("Lisensi tidak mencakup versi aplikasi ini (hak update sampai {}).", l.update_sampai.unwrap().format("%d-%m-%Y")));
    }
    Ok(l)
}

// Lisensi sah membuka semuanya. Tanpa itu: masa coba sejak pasang, lalu transaksi baru dikunci.
pub fn keadaan(lisensi: Option<Result<Lisensi, String>>, hari_ini: NaiveDate, pasang: NaiveDate, data_lama: bool) -> Keadaan {
    let galat = match lisensi {
        Some(Ok(l)) => {
            let sampai = l.berlaku_sampai.map_or("selamanya".into(), |t| format!("sampai {}", t.format("%d-%m-%Y")));
            return Keadaan { terkunci: false, aktif: true, pesan: format!("Lisensi aktif untuk {}, berlaku {sampai}.", l.bengkel) };
        }
        Some(Err(e)) => format!("{e} "),
        None => String::new(),
    };
    let akhir = pasang + Duration::days(if data_lama { HARI_TENGGANG } else { HARI_COBA });
    let sisa = (akhir - hari_ini).num_days();
    let pesan = if sisa > 0 {
        format!("{galat}Masa coba tersisa {sisa} hari.")
    } else {
        format!("{galat}Masa coba habis. Data tetap bisa dilihat dan dibackup, tetapi transaksi baru dikunci.")
    };
    Keadaan { terkunci: sisa <= 0, aktif: false, pesan }
}

pub fn kode_dari(sumber: &str) -> String {
    let h = Sha256::digest(format!("bengkel:{}", sumber.trim().to_lowercase()));
    h[..8].chunks(2).map(|c| format!("{:02X}{:02X}", c[0], c[1])).collect::<Vec<_>>().join("-")
}

// UUID dari SMBIOS (System Information, tipe 1) tidak berubah saat Windows diinstal ulang. Sebagian papan murah
// mengisinya dengan nol atau FF semua: dianggap tidak ada.
pub fn uuid_smbios(tabel: &[u8]) -> Option<String> {
    let data = tabel.get(8..)?; // 8 byte pertama: header RawSMBIOSData
    let mut i = 0;
    while i + 4 <= data.len() {
        let (tipe, panjang) = (data[i], data[i + 1] as usize);
        if panjang < 4 {
            return None;
        }
        if tipe == 1 && panjang >= 0x19 {
            let u = data.get(i + 8..i + 24)?;
            if u.iter().all(|&b| b == 0) || u.iter().all(|&b| b == 0xFF) {
                return None;
            }
            return Some(u.iter().map(|b| format!("{b:02x}")).collect());
        }
        // lompati bagian terformat lalu daftar teks yang diakhiri dua nol
        let mut j = i + panjang;
        while j + 1 < data.len() && !(data[j] == 0 && data[j + 1] == 0) {
            j += 1;
        }
        i = j + 2;
    }
    None
}

#[cfg(windows)]
#[allow(dead_code)] // alat-lisensi tidak membaca perangkat
pub fn kode_perangkat() -> Result<String, String> {
    use windows_sys::Win32::System::SystemInformation::GetSystemFirmwareTable;
    const RSMB: u32 = u32::from_be_bytes(*b"RSMB");
    unsafe {
        let ukuran = GetSystemFirmwareTable(RSMB, 0, std::ptr::null_mut(), 0);
        let mut b = vec![0u8; ukuran as usize];
        if ukuran > 0 && GetSystemFirmwareTable(RSMB, 0, b.as_mut_ptr(), ukuran) == ukuran {
            if let Some(u) = uuid_smbios(&b) {
                return Ok(kode_dari(&u));
            }
        }
    }
    // cadangan: MachineGuid Windows (berubah bila Windows diinstal ulang)
    let h = {
        use std::os::windows::process::CommandExt;
        std::process::Command::new("reg")
            .args(["query", r"HKLM\SOFTWARE\Microsoft\Cryptography", "/v", "MachineGuid", "/reg:64"])
            .creation_flags(0x0800_0000)
            .output()
            .map_err(|e| e.to_string())?
    };
    String::from_utf8_lossy(&h.stdout)
        .split_whitespace()
        .last()
        .filter(|g| g.len() >= 32)
        .map(kode_dari)
        .ok_or_else(|| "Kode perangkat tidak bisa dibaca.".into())
}

#[cfg(test)]
mod tes {
    use super::*;

    fn tgl(s: &str) -> NaiveDate {
        s.parse().unwrap()
    }

    #[test]
    fn tanda_tangan_perangkat_dan_masa_berlaku() {
        let rahasia = [7u8; 32];
        let publik = SigningKey::from_bytes(&rahasia).verifying_key().to_bytes();
        let l = Lisensi { bengkel: "Maju Jaya".into(), perangkat: "AAAA".into(), berlaku_sampai: Some(tgl("2027-01-31")), update_sampai: Some(tgl("2027-06-30")), dibuat: tgl("2026-12-01") };
        let kode = tandatangani(&l, &rahasia);
        let cek = |k: &str, p: &str, hari: &str, build: &str| periksa(k, &publik, p, tgl(hari), tgl(build));

        assert_eq!(cek(&kode, "AAAA", "2027-01-31", "2026-12-01").unwrap(), l);
        let terpotong = format!("  {}\n {} ", &kode[..20], &kode[20..]);
        assert!(cek(&terpotong, "AAAA", "2027-01-01", "2026-12-01").is_ok(), "spasi dari pesan chat diabaikan");
        assert!(cek(&kode, "BBBB", "2027-01-01", "2026-12-01").unwrap_err().contains("perangkat lain"));
        assert!(cek(&kode, "AAAA", "2027-02-01", "2026-12-01").unwrap_err().contains("berakhir"));
        assert!(cek(&kode, "AAAA", "2027-01-01", "2027-07-01").unwrap_err().contains("versi"));

        // isi diubah (tanda tangan lama), tanda tangan kunci lain, dan sampah
        let palsu = Lisensi { perangkat: "BBBB".into(), ..l.clone() };
        let curang = format!("{}.{}", B64.encode(serde_json::to_vec(&palsu).unwrap()), kode.split_once('.').unwrap().1);
        for k in [curang.as_str(), &tandatangani(&palsu, &[8u8; 32]), "abc", "", "a.b"] {
            assert!(cek(k, "BBBB", "2027-01-01", "2026-12-01").unwrap_err().contains("tidak sah"), "{k}");
        }
        assert!(periksa(&kode, &[0u8; 32], "AAAA", tgl("2027-01-01"), tgl("2026-12-01")).is_err(), "kunci publik belum diisi");
    }

    #[test]
    fn masa_coba_dan_tenggang() {
        let pasang = tgl("2026-12-01");
        assert!(!keadaan(None, tgl("2026-12-14"), pasang, false).terkunci);
        assert!(keadaan(None, tgl("2026-12-15"), pasang, false).terkunci);
        assert!(!keadaan(None, tgl("2026-12-07"), pasang, true).terkunci);
        assert!(keadaan(None, tgl("2026-12-08"), pasang, true).terkunci);
        let salah = keadaan(Some(Err("Lisensi berakhir.".into())), tgl("2027-01-01"), pasang, false);
        assert!(salah.terkunci && salah.pesan.starts_with("Lisensi berakhir."));
    }

    #[test]
    fn baca_uuid_smbios() {
        let mut t = vec![0u8; 8];
        t.extend([0, 4, 0, 0, b'x', 0, 0]); // struktur tipe 0 dengan satu teks
        t.extend([1, 0x1B, 1, 0, 0, 0, 0, 0]);
        t.extend(1..=16u8);
        t.extend([0, 0, 0, 0, 0]);
        assert_eq!(uuid_smbios(&t).as_deref(), Some("0102030405060708090a0b0c0d0e0f10"));
        let awal = t.iter().position(|&b| b == 0x1B).unwrap() + 7;
        t[awal..awal + 16].fill(0xFF);
        assert_eq!(uuid_smbios(&t), None);
        assert_eq!(uuid_smbios(&[1, 2, 3]), None);
        assert_eq!(kode_dari("abc").len(), 19);
        assert_eq!(kode_dari(" ABC "), kode_dari("abc"));
    }
}
