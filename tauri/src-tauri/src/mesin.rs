// Server lokal di laptop bengkel: MariaDB (127.0.0.1:3308) lalu Apache + PHP (0.0.0.0:8090), beserta backup dan
// pemulihan. Tidak bergantung pada Tauri supaya seluruh alurnya bisa diuji (lihat tes di bawah).

use std::{
    fs,
    io::{BufRead, BufReader, Read},
    net::TcpStream,
    path::{Path, PathBuf},
    process::{Child, Command, Stdio},
    thread,
    time::{Duration, Instant},
};

use base64::{engine::general_purpose::STANDARD, Engine};
use flate2::{read::GzDecoder, write::GzEncoder, Compression};
use serde::{Deserialize, Serialize};

use crate::lisensi::{self, Keadaan};

pub const PORT_DB: u16 = 3308; // bukan 3306/3307 supaya tidak bentrok dengan XAMPP atau POS Warkop di PC yang sama
pub const PORT: u16 = 8090; // sama dengan aturan firewall di installer.nsh
const DB: &str = "bengkel";
const SIMPAN_BACKUP: usize = 14; // per jenis (harian, manual, dst.)

#[derive(Serialize, Deserialize, Default, Clone)]
#[serde(default)]
pub struct Config {
    db_password: String,
    app_key: String,
    zona: String,
    pub backup_luar: String,   // folder di flashdisk atau Google Drive; kosong = belum diatur
    pub luar_terakhir: String, // waktu salinan luar terakhir yang berhasil
    pub luar_galat: String,
    pub dipasang: Option<chrono::NaiveDate>,  // awal masa coba
    pub hari_terakhir: Option<chrono::NaiveDate>, // jam laptop yang dimundurkan tidak memperpanjang masa coba
}

pub fn baca_config(data: &Path) -> Result<Config, String> {
    match fs::read_to_string(data.join("config.json")) {
        // config rusak tidak diganti diam-diam: password database di dalamnya tidak bisa dibuat ulang
        Ok(t) => serde_json::from_str(&t).map_err(|e| format!("config.json rusak: {e}")),
        Err(e) if e.kind() == std::io::ErrorKind::NotFound => Ok(Config::default()),
        Err(e) => Err(format!("config.json tidak bisa dibaca: {e}")),
    }
}

pub struct Mesin {
    res: PathBuf,
    data: PathBuf,
    pub config: Config,
    db: Option<Child>,
    web: Option<Child>,
    pub publik: [u8; 32],
    pub perangkat: String,
    terkunci: bool, // keadaan yang sedang dipakai server web
}

impl Mesin {
    pub fn buka(res: &Path, data: &Path) -> Result<Self, String> {
        for d in ["log", "backup", "cache", "storage/app/private", "storage/framework/cache/data", "storage/framework/sessions", "storage/framework/views", "storage/logs", "tmp"] {
            fs::create_dir_all(data.join(d)).map_err(|e| format!("Folder data {}: {e}", data.display()))?;
        }
        let mut config = baca_config(data)?;
        if config.db_password.is_empty() {
            if data.join("db").join("mysql").exists() {
                return Err("config.json hilang padahal database sudah ada. Kembalikan file itu, atau ganti nama folder db lalu pulihkan dari backup.".into());
            }
            config.db_password = acak().iter().map(|b| format!("{b:02x}")).collect();
        }
        if config.app_key.is_empty() {
            config.app_key = format!("base64:{}", STANDARD.encode(acak()));
        }
        if config.zona.is_empty() {
            config.zona = "Asia/Jakarta".into(); // ganti di config.json untuk WITA (Asia/Makassar) atau WIT (Asia/Jayapura)
        }
        let m = Mesin {
            res: res.into(),
            data: data.into(),
            config,
            db: None,
            web: None,
            publik: kunci_publik(),
            perangkat: lisensi::kode_perangkat()?,
            terkunci: false,
        };
        m.simpan_config()?;
        Ok(m)
    }

    pub fn simpan_config(&self) -> Result<(), String> {
        let isi = serde_json::to_string_pretty(&self.config).map_err(|e| e.to_string())?;
        let sementara = self.data.join("config.json.baru");
        fs::write(&sementara, isi).and_then(|_| fs::rename(&sementara, self.data.join("config.json"))).map_err(|e| format!("config.json: {e}"))
    }

    pub fn terpasang(&self) -> bool {
        self.data.join("versi").exists()
    }

    // Menyalakan semuanya. `jenis` hanya dipakai pada pemasangan pertama (motor, mobil, keduanya).
    pub fn nyalakan(&mut self, jenis: Option<&str>) -> Result<(), String> {
        if !self.terpasang() && jenis.is_none() {
            return Err("Aplikasi belum disiapkan.".into());
        }
        self.matikan_web();
        self.nyalakan_db()?;
        self.sql("", &format!("CREATE DATABASE IF NOT EXISTS {DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"))?;

        let build = fs::read_to_string(self.res.join("app").join("build.txt")).map_err(|e| format!("build.txt: {e}"))?;
        let lama = fs::read_to_string(self.data.join("versi")).ok();
        self.bersihkan_cache()?;
        self.artisan(&["package:discover"], &[])?;
        if lama.as_deref() != Some(build.as_str()) {
            if lama.is_some() {
                self.cadangkan("sebelum-update")?; // tanpa backup, database tidak disentuh
            }
            self.artisan(&["migrate", "--force"], &[])?;
            if lama.is_none() {
                self.artisan(&["db:seed", "--force"], &[("JENIS_BENGKEL", jenis.unwrap_or("motor"))])?;
            }
            fs::write(self.data.join("versi"), &build).map_err(|e| e.to_string())?;
        }
        self.nyalakan_web()
    }

    // Dipanggil berkala: proses yang mati dinyalakan lagi.
    pub fn periksa(&mut self) -> Result<(), String> {
        if !hidup(&mut self.db) {
            self.matikan_web();
            self.nyalakan_db()?;
        }
        // server web dinyalakan ulang bila mati, atau bila masa coba/lisensi baru saja habis
        if !hidup(&mut self.web) || self.keadaan_lisensi()?.terkunci != self.terkunci {
            self.nyalakan_web()?;
        }
        Ok(())
    }

    // ---- lisensi ----

    fn tanggal_build(&self) -> Result<chrono::NaiveDate, String> {
        let t = fs::read_to_string(self.res.join("app").join("build.txt")).map_err(|e| format!("build.txt: {e}"))?;
        chrono::NaiveDate::parse_from_str(t.get(..8).unwrap_or_default(), "%Y%m%d").map_err(|_| "build.txt tidak berisi tanggal".into())
    }

    pub fn keadaan_lisensi(&mut self) -> Result<Keadaan, String> {
        let sekarang = chrono::Local::now().date_naive();
        let hari_ini = self.config.hari_terakhir.map_or(sekarang, |t| t.max(sekarang));
        let pasang = *self.config.dipasang.get_or_insert(hari_ini);
        if self.config.hari_terakhir != Some(hari_ini) {
            self.config.hari_terakhir = Some(hari_ini);
            self.simpan_config()?;
        }
        let lisensi = match fs::read_to_string(self.data.join("lisensi.txt")) {
            Ok(t) => Some(lisensi::periksa(&t, &self.publik, &self.perangkat, hari_ini, self.tanggal_build()?)),
            Err(e) if e.kind() == std::io::ErrorKind::NotFound => None,
            Err(e) => Some(Err(format!("File lisensi tidak bisa dibaca: {e}."))),
        };
        // transaksi yang lebih tua dari pemasangan = data dipulihkan dari perangkat lain
        let data_lama = self.sql(DB, "SELECT COALESCE(DATEDIFF(CURDATE(), MIN(created_at)), 0) FROM transaksis")
            .ok()
            .and_then(|s| s.parse::<i64>().ok())
            .is_some_and(|umur| umur > (sekarang - pasang).num_days() + 1);
        Ok(lisensi::keadaan(lisensi, hari_ini, pasang, data_lama))
    }

    // Kode yang tidak sah ditolak tanpa menimpa lisensi yang sedang terpasang.
    pub fn aktifkan(&mut self, kode: &str) -> Result<Keadaan, String> {
        let hari_ini = chrono::Local::now().date_naive();
        lisensi::periksa(kode, &self.publik, &self.perangkat, hari_ini, self.tanggal_build()?)?;
        fs::write(self.data.join("lisensi.txt"), kode.trim()).map_err(|e| format!("Lisensi tidak bisa disimpan: {e}"))?;
        let k = self.keadaan_lisensi()?;
        if hidup(&mut self.web) {
            self.nyalakan_web()?;
        }
        Ok(k)
    }

    pub fn matikan(&mut self) {
        self.matikan_web(); // web dulu supaya tidak ada transaksi setengah jalan
        let Some(mut db) = self.db.take() else { return };
        let _ = perintah(&self.res.join("mariadb/bin/mariadb-admin.exe")).arg(self.defaults()).arg("shutdown").status();
        if !tunggu(Duration::from_secs(20), || matches!(db.try_wait(), Ok(Some(_)))) {
            let _ = db.kill(); // InnoDB memulihkan diri saat menyala berikutnya
            let _ = db.wait();
        }
    }

    // ---- database ----

    fn defaults(&self) -> String {
        format!("--defaults-file={}", self.data.join("my.ini").display())
    }

    fn nyalakan_db(&mut self) -> Result<(), String> {
        if hidup(&mut self.db) {
            return Ok(());
        }
        // Port yang sudah terisi berarti proses lain: jangan sampai kita menulis ke database milik orang.
        if TcpStream::connect(("127.0.0.1", PORT_DB)).is_ok() {
            return Err(format!("Port {PORT_DB} sedang dipakai program lain. Nyalakan ulang komputer."));
        }
        let datadir = self.data.join("db");
        let log = self.data.join("log");
        if !datadir.join("mysql").exists() {
            let _ = fs::remove_dir_all(&datadir); // sisa pemasangan yang gagal di tengah jalan (belum ada tabel sistem)
            let catatan = log.join("db-pasang.log");
            let keluar = perintah(&self.res.join("mariadb/bin/mariadb-install-db.exe"))
                .arg(format!("--datadir={}", datadir.display()))
                .arg(format!("--password={}", self.config.db_password))
                .stdout(berkas_log(&catatan)?)
                .stderr(berkas_log(&catatan)?)
                .status()
                .map_err(|e| format!("Gagal menyiapkan database: {e}"))?;
            if !keluar.success() {
                return Err(format!("Gagal menyiapkan database, lihat {}", catatan.display()));
            }
        }
        potong_log(&log.join("db.log"));
        let ini = format!(
            "[mysqld]\nbasedir={}\ndatadir={}\nport={PORT_DB}\nbind-address=127.0.0.1\nlog-error={}\ncharacter-set-server=utf8mb4\n\
             innodb_buffer_pool_size=128M\ninnodb_flush_log_at_trx_commit=1\nmax_allowed_packet=64M\nskip-name-resolve\nmax_connections=50\n\n\
             [client]\nuser=root\npassword={}\nhost=127.0.0.1\nport={PORT_DB}\n",
            miring(&self.res.join("mariadb")),
            miring(&datadir),
            miring(&log.join("db.log")),
            self.config.db_password
        );
        fs::write(self.data.join("my.ini"), ini).map_err(|e| e.to_string())?;
        let anak = perintah(&self.res.join("mariadb/bin/mariadbd.exe"))
            .arg(self.defaults())
            .spawn()
            .map_err(|e| format!("Database tidak bisa dijalankan: {e}"))?;
        masuk_job(&anak);
        self.db = Some(anak);
        // pertama kali InnoDB menyiapkan berkasnya, bisa lebih dari 10 detik di PC lambat
        let siap = tunggu(Duration::from_secs(90), || self.sql("", "SELECT 1").is_ok());
        siap.then_some(()).ok_or_else(|| format!("Database tidak menyala, lihat {}", log.join("db.log").display()))
    }

    pub fn sql(&self, db: &str, kueri: &str) -> Result<String, String> {
        let mut c = perintah(&self.res.join("mariadb/bin/mariadb.exe"));
        c.arg(self.defaults()).args(["--batch", "--skip-column-names", "-e", kueri]);
        if !db.is_empty() {
            c.arg(db);
        }
        let h = c.output().map_err(|e| e.to_string())?;
        if !h.status.success() {
            return Err(format!("Database: {}", String::from_utf8_lossy(&h.stderr).trim()));
        }
        Ok(String::from_utf8_lossy(&h.stdout).trim().to_string())
    }

    // ---- backup dan pulihkan ----

    // Backup lokal wajib berhasil. Gagalnya salinan ke folder luar hanya dicatat (flashdisk bisa saja tercabut).
    pub fn cadangkan(&mut self, jenis: &str) -> Result<PathBuf, String> {
        self.nyalakan_db()?;
        let dir = self.data.join("backup");
        let nama = format!("bengkel-{}-{jenis}.sql.gz", chrono::Local::now().format("%Y%m%d-%H%M%S"));
        let sementara = dir.join("sedang-dibuat.part");
        let hasil = self.dump(&sementara).and_then(|_| periksa_backup(&sementara));
        if let Err(e) = hasil {
            let _ = fs::remove_file(&sementara);
            return Err(format!("Backup gagal: {e}"));
        }
        let berkas = dir.join(&nama);
        fs::rename(&sementara, &berkas).map_err(|e| e.to_string())?;
        pangkas(&dir, jenis);

        if !self.config.backup_luar.is_empty() {
            match salin_luar(&berkas, Path::new(&self.config.backup_luar), jenis) {
                Ok(()) => {
                    self.config.luar_terakhir = chrono::Local::now().format("%Y-%m-%d %H:%M").to_string();
                    self.config.luar_galat.clear();
                }
                Err(e) => self.config.luar_galat = e,
            }
            self.simpan_config()?;
        }
        Ok(berkas)
    }

    fn dump(&self, ke: &Path) -> Result<(), String> {
        let mut anak = perintah(&self.res.join("mariadb/bin/mariadb-dump.exe"))
            .arg(self.defaults())
            .args(["--single-transaction", "--routines", DB])
            .stdout(Stdio::piped())
            .stderr(berkas_log(&self.data.join("log").join("backup.log"))?)
            .spawn()
            .map_err(|e| e.to_string())?;
        let mut gz = GzEncoder::new(fs::File::create(ke).map_err(|e| e.to_string())?, Compression::default());
        let salin = std::io::copy(&mut anak.stdout.take().unwrap(), &mut gz);
        let keluar = anak.wait().map_err(|e| e.to_string())?;
        salin.map_err(|e| e.to_string())?;
        gz.finish().and_then(|f| f.sync_all()).map_err(|e| e.to_string())?;
        keluar.success().then_some(()).ok_or_else(|| "mariadb-dump berhenti dengan galat (lihat log\\backup.log)".into())
    }

    // Backup otomatis: sekali per hari.
    pub fn harian(&mut self) -> Result<(), String> {
        let awalan = format!("bengkel-{}-", chrono::Local::now().format("%Y%m%d"));
        let sudah = daftar_backup(&self.data.join("backup")).iter().any(|n| n.starts_with(&awalan) && n.ends_with("-harian.sql.gz"));
        if !sudah {
            self.cadangkan("harian")?;
        }
        Ok(())
    }

    // Mengganti seluruh isi database dengan isi file backup. Data sekarang dibackup dulu dan dikembalikan bila gagal.
    pub fn pulihkan(&mut self, berkas: &Path) -> Result<(), String> {
        periksa_backup(berkas).map_err(|e| format!("File ini tidak bisa dipakai: {e}"))?;
        // disalin dulu: file sumber bisa berada di folder backup yang dipangkas, atau di flashdisk yang dicabut
        let pilihan = self.data.join("tmp").join("pulihkan.sql.gz");
        fs::copy(berkas, &pilihan).map_err(|e| e.to_string())?;

        self.matikan_web();
        if let Err(e) = self.nyalakan_db() {
            // database rusak: disisihkan (tidak dihapus) lalu dibuat yang baru
            self.matikan();
            let rusak = self.data.join(format!("db-rusak-{}", chrono::Local::now().format("%Y%m%d-%H%M%S")));
            fs::rename(self.data.join("db"), rusak).map_err(|x| format!("{e}. Database lama tidak bisa dipindahkan: {x}"))?;
            self.nyalakan_db()?;
        }
        // database kosong atau setengah jadi (pemasangan gagal) tidak punya data yang perlu diamankan
        let ada = self.sql("", &format!("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='{DB}' AND table_name='pengaturans'"))? != "0";
        let pengaman = if ada { Some(self.cadangkan("sebelum-pulihkan")?) } else { None };

        let hasil = self.impor(&pilihan).and_then(|_| {
            self.bersihkan_cache()?;
            self.artisan(&["package:discover"], &[])?;
            self.artisan(&["migrate", "--force"], &[]) // backup dari versi lama disesuaikan
        });
        if let Err(e) = hasil {
            let Some(p) = pengaman else { return Err(format!("Pemulihan gagal: {e}")) };
            self.impor(&p).map_err(|x| format!("Pemulihan gagal ({e}) dan data lama juga gagal dikembalikan ({x}). Backup: {}", p.display()))?;
            self.nyalakan_web()?;
            return Err(format!("Pemulihan gagal, data sebelumnya sudah dikembalikan. Sebab: {e}"));
        }
        let _ = fs::remove_file(&pilihan);
        let build = fs::read_to_string(self.res.join("app").join("build.txt")).map_err(|e| e.to_string())?;
        fs::write(self.data.join("versi"), build).map_err(|e| e.to_string())?;
        self.nyalakan_web()
    }

    fn impor(&self, berkas: &Path) -> Result<(), String> {
        self.sql("", &format!("DROP DATABASE IF EXISTS {DB}; CREATE DATABASE {DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"))?;
        let catatan = self.data.join("log").join("pulihkan.log");
        let mut anak = perintah(&self.res.join("mariadb/bin/mariadb.exe"))
            .arg(self.defaults())
            .arg(DB)
            .stdin(Stdio::piped())
            .stderr(berkas_log(&catatan)?)
            .spawn()
            .map_err(|e| e.to_string())?;
        let mut isi = GzDecoder::new(fs::File::open(berkas).map_err(|e| e.to_string())?);
        let salin = std::io::copy(&mut isi, &mut anak.stdin.take().unwrap()); // stdin ditutup di akhir baris ini
        let keluar = anak.wait().map_err(|e| e.to_string())?;
        if !keluar.success() {
            return Err(format!("database menolak isi file, lihat {}", catatan.display()));
        }
        salin.map(|_| ()).map_err(|e| e.to_string())
    }

    // ---- Laravel dan Apache ----

    // Semua pengaturan Laravel lewat variabel lingkungan; tidak ada file .env di instalasi klien.
    fn lingkungan(&self, c: &mut Command) {
        c.env("LISENSI_TERKUNCI", if self.terkunci { "true" } else { "false" });
        let data = |p: &str| miring(&self.data.join(p));
        let path = std::env::var("PATH").unwrap_or_default();
        c.env("PATH", format!("{};{path}", self.res.join("php").display()))
            .env("APP_NAME", "Bengkel")
            .env("APP_ENV", "production")
            .env("APP_DEBUG", "false")
            .env("APP_KEY", &self.config.app_key)
            .env("APP_URL", format!("http://127.0.0.1:{PORT}"))
            .env("APP_LOCALE", "id")
            .env("APP_TIMEZONE", &self.config.zona)
            .env("DB_CONNECTION", "mysql")
            .env("DB_HOST", "127.0.0.1")
            .env("DB_PORT", PORT_DB.to_string())
            .env("DB_DATABASE", DB)
            .env("DB_USERNAME", "root")
            .env("DB_PASSWORD", &self.config.db_password)
            .env("SESSION_DRIVER", "database")
            .env("SESSION_LIFETIME", "720")
            .env("CACHE_STORE", "database")
            .env("QUEUE_CONNECTION", "sync")
            .env("LOG_CHANNEL", "stack")
            .env("LOG_STACK", "daily")
            .env("LOG_LEVEL", "warning")
            // HP membuka lewat IP laptop yang bisa berubah, jadi domain login mengikuti alamat yang dipakai
            .env("SANCTUM_STATEFUL_DOMAINS", "__SANCTUM_CURRENT_REQUEST_HOST__")
            .env("LARAVEL_STORAGE_PATH", data("storage"))
            .env("APP_CONFIG_CACHE", data("cache/config.php"))
            .env("APP_ROUTES_CACHE", data("cache/routes.php"))
            .env("APP_SERVICES_CACHE", data("cache/services.php"))
            .env("APP_PACKAGES_CACHE", data("cache/packages.php"))
            .env("APP_EVENTS_CACHE", data("cache/events.php"));
    }

    fn bersihkan_cache(&self) -> Result<(), String> {
        let ini = format!(
            "extension_dir=\"{}\"\nextension=curl\nextension=fileinfo\nextension=gd\nextension=intl\nextension=mbstring\nextension=openssl\n\
             extension=pdo_mysql\nextension=zip\nzend_extension=opcache\nopcache.enable=1\nopcache.validate_timestamps=0\n\
             variables_order=EGPCS\nexpose_php=0\ndisplay_errors=0\nlog_errors=1\nerror_log=\"{}\"\nmemory_limit=512M\nmax_execution_time=120\n\
             upload_max_filesize=8M\npost_max_size=10M\ndate.timezone={}\nsys_temp_dir=\"{tmp}\"\nupload_tmp_dir=\"{tmp}\"\n",
            miring(&self.res.join("php/ext")),
            miring(&self.data.join("log/php.log")),
            self.config.zona,
            tmp = miring(&self.data.join("tmp")),
        );
        fs::write(self.data.join("php.ini"), ini).map_err(|e| e.to_string())?;
        for f in ["config.php", "routes.php", "services.php", "packages.php", "events.php"] {
            match fs::remove_file(self.data.join("cache").join(f)) {
                Err(e) if e.kind() != std::io::ErrorKind::NotFound => return Err(format!("Cache {f}: {e}")),
                _ => {}
            }
        }
        Ok(())
    }

    fn artisan(&self, argumen: &[&str], tambahan: &[(&str, &str)]) -> Result<(), String> {
        let mut c = perintah(&self.res.join("php/php.exe"));
        c.arg("-c").arg(self.data.join("php.ini")).arg(self.res.join("app/artisan")).args(argumen).arg("--no-interaction");
        self.lingkungan(&mut c);
        c.envs(tambahan.iter().copied());
        let h = c.output().map_err(|e| format!("PHP tidak bisa dijalankan: {e}"))?;
        if !h.status.success() {
            let keluaran = format!("{}{}", String::from_utf8_lossy(&h.stdout), String::from_utf8_lossy(&h.stderr));
            let _ = fs::write(self.data.join("log").join("artisan.log"), &keluaran);
            let ringkas: String = keluaran.trim().chars().take(300).collect();
            return Err(format!("{} gagal: {ringkas}", argumen[0]));
        }
        Ok(())
    }

    fn nyalakan_web(&mut self) -> Result<(), String> {
        self.matikan_web();
        if TcpStream::connect(("127.0.0.1", PORT)).is_ok() {
            return Err(format!("Port {PORT} sedang dipakai program lain. Nyalakan ulang komputer."));
        }
        self.terkunci = self.keadaan_lisensi()?.terkunci;
        self.bersihkan_cache()?;
        for a in [["package:discover"], ["config:cache"], ["route:cache"]] {
            self.artisan(&a, &[])?;
        }
        let log = self.data.join("log").join("web.log");
        potong_log(&log);
        potong_log(&self.data.join("log").join("php.log"));
        let apache = miring(&self.res.join("apache"));
        let publik = miring(&self.res.join("app/public"));
        let mut conf = format!("ServerRoot \"{apache}\"\nServerName localhost\nListen 0.0.0.0:{PORT}\n");
        for m in ["authz_core", "dir", "mime", "negotiation", "rewrite"] {
            conf += &format!("LoadModule {m}_module modules/mod_{m}.so\n");
        }
        conf += &format!(
            "LoadModule php_module \"{}\"\nPHPIniDir \"{}\"\n<FilesMatch \\.php$>\n    SetHandler application/x-httpd-php\n</FilesMatch>\n\
             TypesConfig conf/mime.types\nPidFile \"{pid}\"\nDefaultRuntimeDir \"{run}\"\nErrorLog \"{}\"\nLogLevel warn\n\
             ServerTokens Prod\nServerSignature Off\nTraceEnable Off\nThreadsPerChild 64\nEnableSendfile Off\nEnableMMAP Off\n\
             DocumentRoot \"{publik}\"\n<Directory />\n    AllowOverride None\n    Require all denied\n</Directory>\n\
             <Directory \"{publik}\">\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n    DirectoryIndex index.php\n</Directory>\n",
            miring(&self.res.join("php/php8apache2_4.dll")),
            miring(&self.data),
            miring(&log),
            pid = miring(&self.data.join("tmp/httpd.pid")),
            run = miring(&self.data.join("tmp")),
        );
        let berkas = self.data.join("httpd.conf");
        fs::write(&berkas, conf).map_err(|e| e.to_string())?;
        let mut c = perintah(&self.res.join("apache/bin/httpd.exe"));
        // -X: satu proses (tetap multi-thread), sehingga mematikannya tidak menyisakan proses anak yang memegang port
        c.arg("-X").arg("-f").arg(&berkas).stdout(berkas_log(&log)?).stderr(berkas_log(&log)?);
        self.lingkungan(&mut c);
        let anak = c.spawn().map_err(|e| format!("Server tidak bisa dijalankan: {e}"))?;
        masuk_job(&anak);
        self.web = Some(anak);
        if !tunggu(Duration::from_secs(60), sehat) {
            return Err(format!("Server tidak menyala, lihat {} dan folder storage\\logs", log.display()));
        }
        Ok(())
    }

    fn matikan_web(&mut self) {
        if let Some(mut w) = self.web.take() {
            let _ = w.kill();
            let _ = w.wait();
        }
    }
}

// Ditanam saat build dari lisensi.pub. Belum diisi = tidak ada lisensi yang sah.
fn kunci_publik() -> [u8; 32] {
    let t = include_str!("../lisensi.pub").trim();
    let mut k = [0u8; 32];
    if t.len() == 64 {
        for (i, b) in k.iter_mut().enumerate() {
            *b = t.get(i * 2..i * 2 + 2).and_then(|h| u8::from_str_radix(h, 16).ok()).unwrap_or(0);
        }
    }
    k
}

pub fn daftar_backup(dir: &Path) -> Vec<String> {
    let mut semua: Vec<String> = fs::read_dir(dir)
        .into_iter()
        .flatten()
        .filter_map(|e| e.ok())
        .map(|e| e.file_name().to_string_lossy().into_owned())
        .filter(|n| n.starts_with("bengkel-") && n.ends_with(".sql.gz"))
        .collect();
    semua.sort(); // nama memuat tanggal-jam: urut nama = urut waktu
    semua.reverse();
    semua
}

// Hanya menghapus yang lama dari jenis yang sama, supaya backup harian tidak mendesak backup pengaman.
fn pangkas(dir: &Path, jenis: &str) {
    let akhiran = format!("-{jenis}.sql.gz");
    for lama in daftar_backup(dir).iter().filter(|n| n.ends_with(&akhiran)).skip(SIMPAN_BACKUP) {
        let _ = fs::remove_file(dir.join(lama));
    }
}

fn salin_luar(berkas: &Path, tujuan: &Path, jenis: &str) -> Result<(), String> {
    // folder tidak dibuat otomatis: flashdisk yang tercabut harus terlihat sebagai gagal
    if !tujuan.is_dir() {
        return Err(format!("Folder {} tidak ditemukan (flashdisk tercabut?)", tujuan.display()));
    }
    let nama = berkas.file_name().ok_or("nama file kosong")?;
    let sementara = tujuan.join("bengkel-sedang-disalin.part");
    fs::copy(berkas, &sementara).and_then(|_| fs::rename(&sementara, tujuan.join(nama))).map_err(|e| format!("Gagal menyalin: {e}"))?;
    pangkas(tujuan, jenis);
    Ok(())
}

// Backup dianggap utuh bila bisa dibaca sampai habis, berisi tabel aplikasi bengkel, dan ditutup penanda mariadb-dump.
pub fn periksa_backup(berkas: &Path) -> Result<(), String> {
    let f = fs::File::open(berkas).map_err(|e| e.to_string())?;
    let mut baca = BufReader::new(GzDecoder::new(f).take(2 << 30));
    let (mut baris, mut tabel, mut selesai) = (Vec::new(), false, false);
    loop {
        baris.clear();
        if baca.read_until(b'\n', &mut baris).map_err(|_| "file rusak atau bukan backup (.sql.gz)".to_string())? == 0 {
            break;
        }
        tabel |= baris.starts_with(b"CREATE TABLE `pengaturans`");
        selesai |= baris.starts_with(b"-- Dump completed");
    }
    if !tabel {
        return Err("bukan backup aplikasi bengkel".into());
    }
    selesai.then_some(()).ok_or_else(|| "backup terpotong (tidak lengkap)".into())
}

fn hidup(p: &mut Option<Child>) -> bool {
    p.as_mut().is_some_and(|c| matches!(c.try_wait(), Ok(None)))
}

fn miring(p: &Path) -> String {
    p.display().to_string().replace('\\', "/")
}

fn acak() -> [u8; 32] {
    let mut b = [0u8; 32];
    getrandom::getrandom(&mut b).expect("sumber acak Windows tidak tersedia");
    b
}

fn perintah(exe: &Path) -> Command {
    let mut c = Command::new(exe);
    c.stdin(Stdio::null());
    #[cfg(windows)]
    {
        use std::os::windows::process::CommandExt;
        c.creation_flags(0x0800_0000); // CREATE_NO_WINDOW: tanpa jendela hitam
    }
    c
}

fn berkas_log(p: &Path) -> Result<fs::File, String> {
    fs::OpenOptions::new().create(true).append(true).open(p).map_err(|e| format!("Log {}: {e}", p.display()))
}

// log dimulai ulang bila sudah besar; isi lama tidak dibutuhkan setelah sebesar itu
fn potong_log(p: &Path) {
    if fs::metadata(p).is_ok_and(|m| m.len() > 10 << 20) {
        let _ = fs::remove_file(p);
    }
}

fn tunggu(batas: Duration, mut cek: impl FnMut() -> bool) -> bool {
    let mulai = Instant::now();
    while mulai.elapsed() < batas {
        if cek() {
            return true;
        }
        thread::sleep(Duration::from_millis(500));
    }
    false
}

// /api/tampilan membaca database, jadi sekaligus memastikan PHP dan database tersambung.
fn sehat() -> bool {
    ureq::get(&format!("http://127.0.0.1:{PORT}/api/tampilan")).timeout(Duration::from_secs(10)).call().is_ok()
}

#[cfg(windows)]
fn masuk_job(anak: &Child) {
    use std::{os::windows::io::AsRawHandle, sync::OnceLock};
    use windows_sys::Win32::System::JobObjects::{
        AssignProcessToJobObject, CreateJobObjectW, JobObjectExtendedLimitInformation, SetInformationJobObject,
        JOBOBJECT_EXTENDED_LIMIT_INFORMATION, JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE,
    };
    // handle job tidak pernah ditutup: Windows menutupnya saat aplikasi berakhir, lalu semua anaknya ikut dimatikan
    static JOB: OnceLock<usize> = OnceLock::new();
    let job = *JOB.get_or_init(|| unsafe {
        let job = CreateJobObjectW(std::ptr::null(), std::ptr::null());
        let mut info: JOBOBJECT_EXTENDED_LIMIT_INFORMATION = std::mem::zeroed();
        info.BasicLimitInformation.LimitFlags = JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE;
        SetInformationJobObject(
            job,
            JobObjectExtendedLimitInformation,
            &info as *const _ as *const _,
            std::mem::size_of::<JOBOBJECT_EXTENDED_LIMIT_INFORMATION>() as u32,
        );
        job as usize
    });
    unsafe {
        AssignProcessToJobObject(job as _, anak.as_raw_handle() as _);
    }
}

#[cfg(not(windows))]
fn masuk_job(_: &Child) {}

#[cfg(test)]
mod tes {
    use super::*;

    // Login seperti browser di HP: lewat alamat tertentu, dengan cookie CSRF dan session.
    fn login(host: &str) -> u16 {
        masuk(host).0
    }

    // Mencoba membuat transaksi sebagai owner; dipakai memeriksa kunci lisensi.
    fn buat_transaksi() -> u16 {
        let (status, agen, kue, token) = masuk("127.0.0.1");
        assert_eq!(status, 200);
        let asal = format!("http://127.0.0.1:{PORT}");
        let hasil = agen
            .post(&format!("{asal}/api/transaksi"))
            .set("Referer", &format!("{asal}/"))
            .set("Accept", "application/json")
            .set("Content-Type", "application/json")
            .set("Cookie", &kue)
            .set("X-XSRF-TOKEN", &token)
            .send_string(r#"{"jenis":"servis","plat":"B1234XYZ"}"#);
        match hasil {
            Ok(r) => r.status(),
            Err(ureq::Error::Status(k, _)) => k,
            Err(e) => panic!("{e}"),
        }
    }

    // (status login, agen, cookie sesudah login, token CSRF)
    fn masuk(host: &str) -> (u16, ureq::Agent, String, String) {
        let asal = format!("http://{host}:{PORT}");
        let agen = ureq::AgentBuilder::new().timeout(Duration::from_secs(20)).build();
        let r = agen.get(&format!("{asal}/sanctum/csrf-cookie")).set("Referer", &format!("{asal}/")).call().expect("csrf");
        let kue: Vec<String> = r.all("set-cookie").iter().map(|c| c.split(';').next().unwrap().to_string()).collect();
        let token = kue.iter().find_map(|c| c.strip_prefix("XSRF-TOKEN=")).expect("XSRF-TOKEN").replace("%3D", "=");
        let hasil = agen
            .post(&format!("{asal}/api/login"))
            .set("Referer", &format!("{asal}/"))
            .set("Accept", "application/json")
            .set("Content-Type", "application/json")
            .set("Cookie", &kue.join("; "))
            .set("X-XSRF-TOKEN", &token)
            .send_string(r#"{"username":"owner","password":"owner123"}"#);
        match hasil {
            Ok(r) => {
                let baru: Vec<String> = r.all("set-cookie").iter().map(|c| c.split(';').next().unwrap().to_string()).collect();
                let token = baru.iter().find_map(|c| c.strip_prefix("XSRF-TOKEN=")).expect("XSRF-TOKEN").replace("%3D", "=");
                (r.status(), agen, baru.join("; "), token)
            }
            Err(ureq::Error::Status(k, _)) => (k, agen, String::new(), String::new()),
            Err(e) => panic!("{e}"),
        }
    }

    #[test]
    fn retensi_per_jenis() {
        let dir = std::env::temp_dir().join(format!("bengkel-pangkas-{}", std::process::id()));
        fs::create_dir_all(&dir).unwrap();
        for i in 10..10 + SIMPAN_BACKUP + 3 {
            fs::write(dir.join(format!("bengkel-202601{i}-000000-harian.sql.gz")), "x").unwrap();
        }
        fs::write(dir.join("bengkel-20250101-000000-manual.sql.gz"), "x").unwrap();
        pangkas(&dir, "harian");
        let sisa = daftar_backup(&dir);
        assert_eq!(sisa.len(), SIMPAN_BACKUP + 1);
        assert!(sisa[0].starts_with("bengkel-20260126"), "yang terbaru dipertahankan");
        assert!(sisa.iter().any(|n| n.ends_with("manual.sql.gz")));
        fs::remove_dir_all(&dir).unwrap();
    }

    // Perlu isi src-tauri/sumber (npm run siapkan) dan port 3308/8090 kosong.
    #[test]
    #[ignore]
    fn alur_lengkap() {
        let res = Path::new(env!("CARGO_MANIFEST_DIR")).join("sumber");
        let akar = std::env::temp_dir().join(format!("bengkel uji {}", std::process::id())); // sengaja pakai spasi
        let (data, luar) = (akar.join("data"), akar.join("flashdisk"));
        fs::create_dir_all(&luar).unwrap();
        let mut m = Mesin::buka(&res, &data).unwrap();
        let nama = |m: &Mesin| m.sql(DB, "SELECT nilai FROM pengaturans WHERE kunci='nama_bengkel'").unwrap();
        let ubah = |m: &Mesin, v: &str| {
            m.sql(DB, &format!("REPLACE INTO pengaturans (kunci, nilai) VALUES ('nama_bengkel', '{v}')")).unwrap();
        };

        assert!(m.nyalakan(None).is_err(), "pemasangan pertama wajib memilih jenis");
        m.nyalakan(Some("mobil")).unwrap();
        println!("pasang pertama: ok");
        assert_eq!(m.sql(DB, "SELECT nilai FROM pengaturans WHERE kunci='jenis_bengkel'").unwrap(), "mobil");
        assert_eq!(login("127.0.0.1"), 200);
        assert_eq!(login("localhost"), 200, "alamat lain (seperti IP dari HP) juga bisa login");
        let halaman = ureq::get(&format!("http://127.0.0.1:{PORT}/transaksi/12")).call().unwrap().into_string().unwrap();
        assert!(halaman.contains("/spa/"), "refresh di halaman dalam tetap melayani aplikasi");
        println!("login dan halaman: ok");

        m.config.backup_luar = luar.display().to_string();
        ubah(&m, "Sebelum");
        let cadangan = m.cadangkan("manual").unwrap();
        assert_eq!(daftar_backup(&luar).len(), 1, "tersalin ke folder luar");
        ubah(&m, "Sesudah");
        m.pulihkan(&cadangan).unwrap();
        assert_eq!(nama(&m), "Sebelum");
        assert_eq!(login("127.0.0.1"), 200);
        assert!(daftar_backup(&data.join("backup")).iter().any(|n| n.ends_with("sebelum-pulihkan.sql.gz")));
        println!("backup dan pulihkan: ok");

        let palsu = akar.join("palsu.sql.gz");
        fs::write(&palsu, "bukan gzip").unwrap();
        assert!(m.pulihkan(&palsu).is_err());
        let utuh = fs::read(&cadangan).unwrap();
        fs::write(&palsu, &utuh[..utuh.len() / 2]).unwrap();
        assert!(m.pulihkan(&palsu).is_err());
        assert_eq!(nama(&m), "Sebelum", "file rusak tidak menyentuh data");
        println!("file rusak ditolak: ok");

        m.config.backup_luar = akar.join("tidak-ada").display().to_string();
        m.cadangkan("manual").expect("backup lokal tetap jadi walau folder luar hilang");
        assert!(!m.config.luar_galat.is_empty());

        // update: build baru membuat backup dulu, data bertahan, seed tidak diulang
        m.matikan();
        assert!(fs::read_to_string(data.join("log/db.log")).unwrap().contains("Shutdown complete"), "database dimatikan rapi, bukan dibunuh");
        fs::write(data.join("versi"), "versi-lama").unwrap();
        let mut m = Mesin::buka(&res, &data).unwrap();
        m.nyalakan(None).unwrap();
        assert!(daftar_backup(&data.join("backup")).iter().any(|n| n.ends_with("sebelum-update.sql.gz")));
        assert_eq!(nama(&m), "Sebelum");
        println!("update: ok");

        // laptop baru: data kosong, langsung pulihkan dari flashdisk
        m.matikan();
        let mut baru = Mesin::buka(&res, &akar.join("laptop-baru")).unwrap();
        let manual = daftar_backup(&luar).into_iter().find(|n| n.ends_with("-manual.sql.gz")).unwrap();
        baru.pulihkan(&luar.join(manual)).unwrap();
        assert_eq!(nama(&baru), "Sebelum");
        assert_eq!(login("127.0.0.1"), 200);
        println!("pulihkan di laptop baru: ok");

        // lisensi: masa coba habis mengunci transaksi baru, kode sah membukanya
        assert_eq!(buat_transaksi(), 201, "masih masa coba");
        baru.config.dipasang = Some(chrono::Local::now().date_naive() - chrono::Duration::days(30));
        baru.periksa().unwrap();
        assert_eq!(buat_transaksi(), 403, "masa coba habis");
        assert_eq!(login("127.0.0.1"), 200, "data tetap bisa dibuka");
        baru.cadangkan("manual").expect("backup tetap bisa");
        let rahasia = [9u8; 32];
        baru.publik = ed25519_dalek::SigningKey::from_bytes(&rahasia).verifying_key().to_bytes();
        let mut l = lisensi::Lisensi { bengkel: "Uji".into(), perangkat: "0000-0000-0000-0000".into(), berlaku_sampai: None, update_sampai: None, dibuat: chrono::Local::now().date_naive() };
        assert!(baru.aktifkan(&lisensi::tandatangani(&l, &rahasia)).is_err(), "lisensi perangkat lain");
        assert_eq!(buat_transaksi(), 403);
        l.perangkat = baru.perangkat.clone();
        assert!(baru.aktifkan(&lisensi::tandatangani(&l, &rahasia)).unwrap().aktif);
        assert_eq!(buat_transaksi(), 201, "lisensi membuka transaksi");
        println!("lisensi: ok");

        // server mati sendiri dinyalakan lagi
        baru.matikan_web();
        baru.periksa().unwrap();
        assert!(sehat());
        baru.matikan();
        assert!(TcpStream::connect(("127.0.0.1", PORT)).is_err() && TcpStream::connect(("127.0.0.1", PORT_DB)).is_err(), "tidak ada proses tertinggal");
        let _ = fs::remove_dir_all(&akar);
    }
}
