# Nol Tahun

[![Tests](https://github.com/N-VenZ13/job-hunt_with-laravelgo/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/N-VenZ13/job-hunt_with-laravelgo/actions/workflows/tests.yml)

> Semua lowongan developer junior, satu tempat, tanpa buka 10 website.

Nol Tahun mengumpulkan lowongan IT dari berbagai sumber terbuka secara otomatis, merapikannya ke satu format, membuang duplikat, lalu menampilkannya dalam satu halaman yang bisa dicari dan difilter. Sumbernya API lowongan remote dan halaman karier perusahaan, termasuk perusahaan teknologi di Indonesia.

> **Status:** Ketiga tahap selesai: MVP (pengumpulan, normalisasi, pencarian), fitur pengguna (akun, alert, tracker, email harian), dan pembeda (auto-tagging stack, statistik, status sumber, benchmark). Rinciannya ada di [Roadmap](#roadmap).

## Tampilan

![Halaman utama: grafik lowongan per tahun pengalaman dan daftar yang menerima 0 tahun](docs/images/job-list.png)

| Statistik | Status sumber |
|---|---|
| ![Halaman statistik: skill paling dicari menurut jumlah perusahaan](docs/images/stats.png) | ![Halaman status: kesehatan, keberhasilan, dan durasi setiap sumber](docs/images/source-status.png) |

Data asli dari sumber-sumber di bawah, diambil 30 Desember 2026.

## Arsitektur

Project ini terdiri dari dua aplikasi yang berbagi satu database PostgreSQL.

```mermaid
flowchart LR
    subgraph Sumber["Sumber"]
        A1[API lowongan remote<br/>Remotive, Himalayas]
        A2[Halaman karier perusahaan<br/>Greenhouse, Workable,<br/>SmartRecruiters, Lever]
        A3[Input manual admin<br/>tabel manual_listings]
    end
    subgraph Go["fetcher (Go)"]
        S[Scheduler] --> F[Fetcher paralel<br/>maks. 8 goroutine sekaligus]
        F --> N[Normalizer +<br/>auto-tagging]
        N --> D[Deduplikasi]
        F --> L[Log fetch +<br/>jenis error]
    end
    A1 --> F
    A2 --> F
    A3 --> F
    D --> DB[(PostgreSQL)]
    L --> DB
    subgraph Laravel["web (Laravel)"]
        W[Website: cari & filter,<br/>akun, alert, tracker]
        ST["/stats dan /status"]
        SC[Scheduler 07.00 WIB] --> Q[Queue]
        Q --> M[Matcher] --> E[Email ringkasan harian]
    end
    DB --> W
    DB --> ST
    DB --> M
```

- **fetcher (Go)** berjalan di belakang layar: mengambil data dari banyak sumber secara bersamaan (goroutine, dengan batas paralel), menormalisasi, mendeteksi teknologi yang disebut, menghapus duplikat, lalu menyimpan ke database. Setiap sumber adalah *adapter* terpisah dengan jadwalnya sendiri, dan setiap percobaan dicatat beserta jenis error-nya.
- **web (Laravel)** adalah website untuk pengguna: pencarian dan filter lowongan, akun, alert (pencarian tersimpan), tracker lamaran, statistik, status sumber, dan halaman admin untuk lowongan manual. Setiap pagi scheduler-nya memasukkan pekerjaan ke queue, lalu worker mencocokkan lowongan baru dengan alert dan mengirim satu email ringkasan per pengguna.

## Keputusan desain

| Keputusan | Alasan |
|---|---|
| Go dan Laravel berbagi database, tanpa API internal | Paling sederhana; fetcher dan website bisa berjalan atau mati secara independen |
| Hanya Laravel yang memegang migration | Satu sumber kebenaran untuk skema; Go hanya membaca/menulis data |
| Setiap sumber data adalah *adapter* terpisah | Sumber baru bisa ditambah tanpa mengubah kode inti |
| Input manual lewat tabel tersendiri yang dibaca fetcher | Semua lowongan melewati normalisasi dan deduplikasi yang sama |
| PostgreSQL | Upsert (`ON CONFLICT`) dan full-text search bawaan |
| Waktu disimpan dalam UTC, termasuk zona waktu sesi koneksi PostgreSQL | Ditampilkan dalam Asia/Jakarta di sisi website. Laravel mengirim waktu tanpa offset, sehingga koneksinya dipaksa ke UTC (`'timezone' => 'UTC'` di `config/database.php`); tanpa itu, server PostgreSQL dengan zona lokal (misalnya Asia/Bangkok) menyimpan waktu bergeser beberapa jam |
| Paralel dengan `sync.WaitGroup`, bukan `errgroup` | Kegagalan satu sumber tidak boleh membatalkan sumber lain, jadi pembatalan otomatis `errgroup` tidak dibutuhkan; cukup standard library |
| Paralelisme dibatasi (`FETCH_CONCURRENCY`, bawaan 8) dengan semaphore dari *buffered channel* | Tanpa batas, puluhan sumber sekaligus akan mengantre di pool koneksi database (bawaan pgx: `max(4, jumlah CPU)`) dan membanjiri sumber dengan request bersamaan dari satu IP. Benchmark di bawah menunjukkan batas 8 tetap jauh lebih cepat daripada berurutan |
| Lowongan disimpan berurutan menurut `dedup_hash` | Transaksi paralel selalu mengunci baris dengan urutan yang sama, sehingga terhindar dari deadlock |
| Satu adapter per jenis ATS, perusahaan diatur lewat kolom `adapter` + `board` | Menambah perusahaan cukup satu baris data; hanya jenis sumber baru yang butuh kode |
| Autentikasi dengan Laravel Fortify, tampilan Blade sendiri | Logika login, reset password, dan rate limit memakai package resmi yang masih dirawat; tampilan tetap di tangan kita. Breeze tidak dipakai karena sudah tidak dikembangkan sejak Laravel 12 |
| Email alert: satu email ringkasan per pengguna per hari, dikirim lewat queue | Perintah terjadwal hanya menitipkan satu job per pengguna ke queue; worker yang mengirim. Email yang gagal dicoba ulang sendiri tanpa menghambat pengguna lain, dan pengguna dengan 10 alert tetap menerima satu email, bukan sepuluh |
| Lowongan yang sudah dikirim dicatat di `job_alert_deliveries` (unik per alert + lowongan) | Job di queue bisa berjalan dua kali; catatan ini membuat pengiriman idempoten. Pencatatan dan pengiriman ada dalam satu transaksi, jadi kalau pengiriman gagal, retry mengirim lowongan yang sama |
| Pencarian memakai full-text search PostgreSQL: kolom `search_vector` (*generated column*, indeks GIN) dengan bobot judul, perusahaan, dan deskripsi | PostgreSQL mengisi kolomnya sendiri, jadi fetcher Go tidak perlu tahu. Bobot membuat satu kolom cukup untuk pencarian dengan dan tanpa deskripsi. Kamus `simple` dipakai karena kamus `english` menyamakan "developer" dengan "development" (cocok dengan 100 dari 119 lowongan). Garis miring diganti spasi karena "PHP/Laravel" dibaca PostgreSQL sebagai satu alamat file |
| Alert menyimpan pengalaman persis seperti nilainya di URL (`0` sampai `8`, atau `unknown`) | Email dan halaman daftar memakai filter yang sama, jadi arti "0 tahun" tidak bisa berbeda di antara keduanya. Kolomnya teks karena `unknown` juga pilihan, dan kosong berarti semua pengalaman |
| Alert menyimpan teknologi sebagai `tag_id`, dan tag yang masih dipakai alert tidak bisa dihapus (`restrictOnDelete`) | Kata kunci alert hanya mencari di judul dan perusahaan, sedangkan teknologi biasanya disebut di deskripsi. Kalau penghapusan tag mengosongkan kolomnya, alert yang hanya berisi teknologi berubah menjadi alert tanpa filter dan mengirim semua lowongan baru |
| Izin email per sumber lewat kolom `sources.allow_email`, bawaannya mati | Sumber baru tidak ikut email sebelum ketentuannya dicek. Lupa mengatur seeder berarti tidak ada email, bukan email yang melanggar ketentuan sumber |
| "Skill paling dicari" diurutkan menurut jumlah perusahaan, bukan jumlah lowongan | Satu perusahaan bisa membuka puluhan posisi dengan stack yang sama (di data kita, satu perusahaan menyumbang separuh lowongan); menghitung perusahaan membuat urutannya tidak didominasi satu pemberi kerja. Jumlah lowongan tetap ditampilkan |
| Statistik dihitung di database (`GROUP BY`) tanpa cache | Beberapa query agregasi kecil yang dibantu index; cache baru ditambahkan kalau terbukti lambat |
| Jenis error fetch diklasifikasikan di Go dari tipenya, bukan dari teks pesannya | Go masih punya tipe error (`errors.Is`/`errors.As`: timeout, status HTTP, format berubah); mencocokkan teks di PHP akan rusak diam-diam saat pesan diubah. Halaman status publik hanya menampilkan kategori, karena pesan lengkap bisa memuat SQL, nama constraint, atau URL internal |
| Deskripsi dari halaman karier perusahaan hanya ditampilkan sebagai ringkasan | Teks itu milik perusahaan dan tidak disertai izin pemakaian ulang; pembaca diarahkan ke halaman aslinya. Sumber yang mengizinkan (Remotive) ditampilkan penuh |

## Struktur folder

```
.
├── compose.yaml              # Semua bagian dalam container
├── docs/images/              # Tangkapan layar untuk README
├── web/                      # Aplikasi Laravel: website, migration, seeder
│   ├── app/Models/           # JobListing, Source, Tag, JobAlert, JobApplication
│   ├── app/Queries/          # Pencarian lowongan, statistik, dan status sumber
│   ├── app/Jobs/, app/Mail/  # Pengiriman email alert lewat queue
│   └── database/migrations/  # Satu-satunya pemilik skema database
└── fetcher/                  # Worker Go
    ├── cmd/fetcher/          # Program utama: scheduler, flag -once
    └── internal/
        ├── source/           # Interface adapter + adapter per sumber (remotive, himalayas, greenhouse, workable, smartrecruiters, lever, manual)
        ├── normalize/        # HTML ke teks, gaji, level, lokasi, dedup hash, auto-tagging
        ├── runner/           # Fetch paralel dengan batas, jadwal per sumber, jenis error, benchmark
        └── store/            # Upsert ke PostgreSQL, penutupan lowongan basi, fetch_logs
```

## Menjalankan dengan Docker

Cara tercepat untuk mencoba project ini. Yang dibutuhkan hanya [Docker](https://docs.docker.com/get-started/get-docker/) dengan Compose; PHP, Go, Node, dan PostgreSQL tidak perlu dipasang.

1. Salin pengaturan, lalu isi `DB_PASSWORD` di `.env` dengan password bebas (huruf dan angka saja):

   ```bash
   cp .env.example .env
   ```

2. Buat kunci aplikasi, lalu salin hasilnya (`base64:...`) ke `APP_KEY` di `.env`. Perintah ini sekaligus membangun image, jadi yang pertama agak lama:

   ```bash
   docker compose run --rm --no-deps web php artisan key:generate --show
   ```

3. Nyalakan semuanya, lalu buka <http://localhost:8000>. Lowongan mulai muncul setelah fetch pertama selesai:

   ```bash
   docker compose up -d --build
   ```

| Service | Isi |
|---|---|
| `db` | PostgreSQL 18; datanya disimpan di volume `db-data` |
| `migrate` | Migration dan daftar sumber; berjalan sekali setiap start, lalu selesai. Service lain menunggunya |
| `web` | Website di FrankenPHP (server web dan PHP dalam satu proses) |
| `queue`, `scheduler` | Image yang sama dengan `web`: pengirim email dan penjadwalnya |
| `fetcher` | Binary Go di image tanpa shell |

Perintah yang sering dipakai:

```bash
docker compose logs -f fetcher                                  # ikuti proses fetch
docker compose logs queue                                       # termasuk isi email, karena email tidak benar-benar dikirim
docker compose exec web php artisan users:admin email@contoh.com
docker compose down                                             # matikan, data tetap ada
docker compose down --volumes                                   # matikan dan HAPUS semua data
```

Website hanya bisa dibuka dari komputer yang sama. Susunan ini untuk mencoba project, bukan untuk server publik: tidak ada HTTPS maupun backup. Untuk mengubah kode, pakai cara di bawah.

## Menjalankan secara lokal

### Kebutuhan

- PHP 8.4+ dengan ekstensi `pdo_pgsql` (dependency Composer menolak versi yang lebih lama). Pastikan `php -v` di terminal menunjukkan 8.4: di Windows, PHP lain di PATH (misalnya bawaan XAMPP) bisa terpilih lebih dulu
- Composer 2
- Node.js 22+
- PostgreSQL (dikembangkan dengan PostgreSQL 18)
- Go 1.27+

### Website (Laravel)

```bash
cd web
composer install
npm install
cp .env.example .env        # lalu isi DB_PASSWORD
php artisan key:generate
php artisan migrate
php artisan db:seed           # daftar sumber data (tabel sources)
composer run dev
```

Buat dulu database dan user PostgreSQL sesuai nilai `DB_DATABASE` dan `DB_USERNAME` di `.env`.

Halaman yang tersedia:

- `/` — halaman utama. Pilihan utamanya adalah **pengalaman**: grafik kotak menunjukkan berapa lowongan yang meminta 0 sampai 8+ tahun, dan memilih angka menampilkan semua yang bisa dilamar (meminta tahun itu atau kurang), ditambah "Selangkah lagi" untuk yang meminta satu tahun lebih. Hitungan grafik mengikuti filter lain, misalnya hanya Jakarta. Pencarian kata kunci mencocokkan setiap kata di judul atau perusahaan, dengan urutan bebas; "Cari juga di deskripsi" memperluasnya, dan lowongan yang cocok di judul atau perusahaan tetap tampil lebih dulu. Filter lainnya: lokasi, tipe kerja (remote/hybrid/on-site), level, dan teknologi. Setiap filter aktif tampil sebagai tombol yang bisa dihapus satu per satu, dan semuanya tersimpan di URL, jadi hasil pencarian bisa dibagikan.
- `/jobs/{id}` — detail lowongan dengan pengalaman yang diminta sebagai angka besar, deskripsi, dan tombol menuju halaman asli di sumbernya, yang di HP selalu menempel di bawah layar. Di bawahnya ada paling banyak tiga lowongan lain yang meminta pengalaman sama, diurutkan dari yang teknologinya paling mirip. Untuk lowongan dari halaman karier perusahaan, deskripsinya hanya ringkasan (600 karakter pertama) dengan tautan ke teks lengkap. Lowongan yang sudah ditutup tetap bisa dibuka, dengan keterangan bahwa lowongan itu sudah tidak tercantum.

- `/register`, `/login`, `/forgot-password` — akun pengguna (dibangun dengan [Laravel Fortify](https://github.com/laravel/fortify), tampilan sendiri). Login dibatasi 5 percobaan per menit per email dan IP. Form lupa password memberi jawaban yang sama untuk email terdaftar maupun tidak, supaya tidak bisa dipakai mengecek siapa yang punya akun.
- `/alerts` — **Alert saya**: pencarian yang disimpan (kata kunci, lokasi, pengalaman, level, tipe kerja, teknologi; minimal satu, maksimal 10 per pengguna). Dibuat dari formulir di halaman itu, atau dari tombol "Simpan pencarian ini sebagai alert" di halaman daftar. Alert aktif dikirim lewat email harian.
- `/applications` — **Lamaran saya**: tracker lowongan yang disimpan, dengan status (disimpan, dilamar, interview, tawaran, ditolak) dan catatan pribadi. Lowongan disimpan dari halaman daftar atau halaman detail.
- `/admin/listings` — **Kelola lowongan**: admin menambah, mengubah, dan menghapus lowongan lokal yang tidak ada di sumber terbuka. Tautan ke pengumuman asli dan tanggal terakhir tampil (maksimal 90 hari) wajib diisi. Pengguna lain mendapat 404. Hak admin hanya bisa diberikan dari server: `php artisan users:admin email@contoh.com` (cabut dengan `--revoke`).
- `/stats` — **Statistik**: skill paling dicari (bisa dipersempit per kategori), lowongan terbuka per kota, dan lowongan baru per minggu selama 12 minggu terakhir (Senin–Minggu WIB). Semua angka mentah ikut ditampilkan, tanpa library grafik.
- `/status` — **Status sumber**: untuk setiap sumber, percobaan terakhir, kapan terakhir berhasil, tingkat keberhasilan dan rata-rata durasi 7 hari, jumlah lowongan terbuka, serta jenis error terakhir (tanpa pesan mentah). Sumber aktif yang belum berhasil diambil lebih dari 24 jam ditandai "Tertinggal".
- Setelah mendaftar, pengguna menerima tautan verifikasi email. Website bisa dipakai tanpa verifikasi, tetapi email alert hanya dikirim ke alamat yang sudah diverifikasi, supaya tidak ada yang menerima email tanpa pernah mendaftar.

`composer run dev` menjalankan server, worker queue, dan Vite sekaligus. Penampil log `php artisan pail` sengaja tidak ikut, karena butuh ekstensi `pcntl` yang tidak ada di PHP Windows; log bisa diikuti dengan `Get-Content storage/logs/laravel.log -Wait` (PowerShell) atau `tail -f storage/logs/laravel.log`. Isi `APP_URL` di `.env` dengan alamat yang dibuka di browser (misalnya `http://127.0.0.1:8000`), karena tautan di email dibuat dari situ.

Di lingkungan lokal `MAIL_MAILER=log`, jadi email (misalnya tautan reset password) tidak benar-benar dikirim, melainkan ditulis ke `storage/logs/laravel.log`.

Waktu disimpan dalam UTC dan ditampilkan dalam WIB (`display_timezone` di `config/app.php`).

#### Email alert harian

Setiap pukul 07.00 WIB, scheduler menjalankan `alerts:send-daily`. Perintah ini memasukkan satu job per pengguna (email terverifikasi, punya alert aktif) ke queue database. Worker lalu mengirim satu email berisi lowongan baru untuk setiap alert: lowongan terbuka yang pertama kali terlihat dalam 7 hari terakhir dan belum pernah dikirim untuk alert itu, maksimal 10 per alert ditambah tautan ke sisanya. Pengguna tanpa lowongan baru tidak menerima email.

Agar email benar-benar terkirim, dua proses ini perlu berjalan (`composer run dev` sudah menjalankan `queue:listen`):

```bash
php artisan schedule:work   # di server cukup cron tiap menit: php artisan schedule:run
php artisan queue:work
```

Untuk mencoba tanpa menunggu pukul 07.00:

```bash
php artisan alerts:send-daily
php artisan queue:work --stop-when-empty
# email muncul di storage/logs/laravel.log (MAIL_MAILER=log)
```

Tautan di email dibuat dari `APP_URL`, jadi sesuaikan nilainya dengan alamat website (misalnya `http://localhost:8000`).

#### Test

Feature test Laravel memakai PostgreSQL, bukan SQLite, karena skemanya memakai fitur khas PostgreSQL (full-text search, `ILIKE`, CHECK constraint, `jsonb`). Database test-nya terpisah dari milik test Go:

```bash
# sekali saja, sebagai superuser postgres
psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE jobhunt_web_test OWNER jobhunt;"

cd web
php artisan test
```

Nama database test diatur di `phpunit.xml`, dan skemanya dibuat ulang otomatis oleh `RefreshDatabase`. Sebagai pengaman, test menolak berjalan jika nama database tidak berakhiran `_test`.

### Fetcher (Go)

Jalankan migration dan seeder Laravel terlebih dahulu, karena skema dan daftar sumber dikelola oleh Laravel.

```bash
cd fetcher
cp .env.example .env        # isi DB_PASSWORD, sama dengan web/.env
go test ./...
go run ./cmd/fetcher -once  # ambil semua sumber yang sudah waktunya, lalu keluar
go run ./cmd/fetcher        # scheduler: langsung jalan, lalu tiap FETCH_INTERVAL; berhenti dengan Ctrl+C
```

Cara kerja satu putaran:

1. Ambil sumber yang aktif di tabel `sources` dan punya adapter di Go.
2. Lewati sumber yang belum waktunya. Jarak minimum (`MinInterval`) ditentukan oleh tiap adapter sesuai ketentuan sumbernya, dan dihitung dari **percobaan terakhir** di `fetch_logs`, termasuk yang gagal, supaya sumber yang sedang error tidak diminta ulang terlalu sering.
3. Ambil semua sumber yang sudah waktunya **secara paralel** (satu goroutine per sumber, paling banyak `FETCH_CONCURRENCY` sekaligus; `0` berarti tanpa batas, `1` berarti berurutan). Satu sumber yang gagal, timeout, atau bahkan panic tidak menghentikan sumber lain.
4. Normalisasi (termasuk deteksi teknologi, lihat di bawah), lalu simpan dalam satu transaksi per sumber, dan catat hasilnya ke `fetch_logs`.

**Auto-tagging.** Normalizer mendeteksi teknologi yang disebut di judul dan deskripsi (sekitar 45 tag: bahasa, framework, database, cloud, tool) dengan kamus di `internal/normalize/tags.go`. Saat start, fetcher menyelaraskan tabel `tags` dengan kamus itu, dan setiap kali lowongan disimpan, tag-nya diganti dengan hasil deteksi terbaru. Nama yang juga kata biasa ditangani khusus: "Go" hanya dihitung di konteks teknologi ("Golang", "(Go)", "Go, Python", "Go developer"), "Swift" dan "Rails" harus berhuruf kapital, dan "React Native" tidak ikut dihitung sebagai React. Lowongan yang menyebut lebih dari 15 teknologi dianggap menempelkan daftar (misalnya agensi perekrutan yang menyebut semua keahlian yang mereka layani), jadi hanya judulnya yang dipakai.

**Level dan pengalaman.** Level dibaca dari judul ("Senior", "Junior", "Intern", "Lead", "Manager", ...). Kalau judul tidak menyebutnya, normalizer membaca pengalaman minimal yang diminta deskripsi ("2+ years of experience", "at least 3 years", "minimal 1 tahun", "dua tahun pengalaman"; "fresh graduate" dan "entry level" berarti 0) lalu menentukan level: 0–2 tahun junior, 3–4 mid, 5+ senior. Pengalaman juga dibaca dari judul ("iOS Engineer - Freshgraduate"), dan judul didahulukan. Magang yang tidak menyebut syarat dihitung 0 tahun, dengan label "Tanpa syarat pengalaman", karena sebagian magang hanya menerima mahasiswa aktif. Hanya kalimat yang berbentuk syarat yang dihitung, jadi "berdiri sejak 10 tahun" atau "kontrak 2 tahun" diabaikan. Angkanya disimpan di `min_experience_years` dan tampil sebagai label ("Min. 2 thn pengalaman"). Level, pengalaman, dan tag dihitung ulang setiap kali lowongan disimpan, sehingga perbaikan aturan ikut memperbaiki lowongan lama.

**Lokasi.** Teks lokasi dirapikan tanpa membuang nama tempat: "Jakarta, Jakarta, Indonesia" menjadi "Jakarta, Indonesia", dan "Kecamatan Setiabudi, Daerah Khusus Ibukota Jakarta" menjadi "Setiabudi, Jakarta". Supaya aturan baru juga sampai ke lowongan yang sudah ditutup, fetcher menerapkannya ke semua lokasi tersimpan saat start; menjalankannya berulang kali tidak mengubah apa-apa lagi.

**Beberapa kantor.** Perusahaan sering membuka posisi yang sama di beberapa kantor, dengan satu posting per kantor (Workable bahkan mengirim ID yang sama berulang kali). Semua posting dari satu fetch digabung dulu (`normalize.Combine`), lalu disimpan sebagai satu lowongan dengan semua lokasinya: "Jakarta, Indonesia; Bangkok, Thailand". Kantor di Indonesia ditulis paling depan, dan posting-nya yang menentukan deskripsi. Hasilnya tidak bergantung pada urutan posting dari sumber. Urutan itu juga disimpan di `job_listing_sources.position`, supaya tombol lamar membuka posting untuk kantor Indonesia dan melewati posting yang sudah dihapus perusahaannya.

**Perubahan di sumber.** Judul, deskripsi, lokasi, dan gaji mengikuti versi terbaru dari sumbernya, supaya pelamar tidak membaca syarat yang sudah diganti. Pengecualiannya: selama lowongan yang sama masih ada di dua sumber, teksnya tidak diubah, karena keduanya akan saling menimpa. Tanggal terbit selalu yang pertama, karena sebagian sumber terus memperbaruinya.

Setiap kegagalan dicatat dengan jenisnya di `fetch_logs.error_kind` (`timeout`, `unreachable`, `rate_limited`, `server_error`, `http_error`, `bad_response`, `no_listings`, `save_failed`, `cancelled`, `internal`). Adapter membungkus status HTTP sebagai `source.StatusError` dan data yang tidak bisa dibaca sebagai `source.ErrBadResponse`, lalu runner menentukan jenisnya dengan `errors.Is`/`errors.As`.

Hasil kosong dari sumber dianggap gagal dan tidak disimpan, karena menyimpan daftar kosong akan menutup semua lowongan sumber itu. Pengecualiannya papan karier perusahaan yang masih berisi lowongan tetapi tidak ada yang IT: adapter mengembalikan `source.ErrNoITRoles`, lalu runner mencatatnya berhasil dan menutup lowongan lama sumber itu. Tanda ini hanya dikirim kalau semua lowongan di papan itu terbaca. Papan yang benar-benar kosong tetap tercatat gagal, karena tidak bisa dibedakan dari gangguan.

#### Benchmark: paralel vs berurutan

```bash
cd fetcher
go test ./internal/runner -run '^$' -bench RunOnce -benchtime 3x
```

Benchmark ini menjalankan runner, adapter Greenhouse, dan normalizer yang sungguhan terhadap server palsu (`httptest`). Setiap server diberi jeda yang meniru waktu respons sumber asli di halaman `/status` (0,4–3,3 detik), dibagi sepuluh supaya benchmark cepat: 40, 60, 90, 110, 160, dan 330 ms, berulang. Penyimpanan memakai store palsu di memori, jadi waktu database tidak ikut diukur.

Hasil di Intel Core i5-10310U (4 core / 8 thread), Windows, Go 1.27, median dari 3 kali percobaan:

| Sumber | Berurutan (batas 1) | Batas 4 | Batas 8 | Tanpa batas | Percepatan tanpa batas |
|---:|---:|---:|---:|---:|---:|
| 6 | 0,81 dtk | 0,33 dtk | 0,33 dtk | 0,33 dtk | 2,4× |
| 24 | 3,24 dtk | 0,90 dtk | 0,53 dtk | 0,33 dtk | 9,7× |

Cara membacanya:

- **Berurutan ≈ jumlah semua jeda** (6 sumber: 790 ms), **paralel ≈ jeda sumber yang paling lambat** (330 ms). Makin banyak sumber, makin besar selisihnya: dengan 24 sumber, paralel penuh hampir 10× lebih cepat.
- Dengan 6 sumber, batas 4 sudah sama cepatnya dengan tanpa batas, karena sumber paling lambat (330 ms) menentukan total waktu dan sumber lain selesai lebih dulu.
- Dengan 24 sumber, batas 8 tetap 6× lebih cepat daripada berurutan, sambil menjaga beban ke database dan ke sumber. Itu sebabnya batas bawaan di produksi adalah 8.
- Angka ini mengukur waktu tunggu jaringan, bagian yang memang paling diuntungkan oleh goroutine. Dengan database sungguhan, pool koneksi menjadi batas tambahan saat menyimpan.

#### Test database

Test paket `internal/store` berjalan terhadap PostgreSQL sungguhan (perilaku `ON CONFLICT`, constraint, dan transaksi hanya bisa dibuktikan di database). Test ini **mengosongkan tabel**, jadi selalu memakai database terpisah:

```bash
# sekali saja, sebagai superuser postgres
psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE jobhunt_test OWNER jobhunt;"

# samakan skemanya lewat migration Laravel (env var mengalahkan nilai di .env)
cd web
DB_DATABASE=jobhunt_test php artisan migrate

# isi TEST_DB_DATABASE=jobhunt_test di fetcher/.env, lalu
cd ../fetcher
go test ./internal/store -v
```

Tanpa `TEST_DB_DATABASE`, test database dilewati (skip). Sebagai pengaman, test menolak berjalan jika nama database tidak berakhiran `_test` atau sama dengan `DB_DATABASE`. Ulangi `migrate` ke `jobhunt_test` setiap kali ada migration baru.

#### Test otomatis (CI)

Setiap push menjalankan semua test di GitHub Actions (`.github/workflows/tests.yml`): test Laravel dan Go di dua mesin Linux terpisah, masing-masing dengan PostgreSQL 18 sementara. Mesin ketiga mengikuti langkah Docker di atas, lalu memastikan satu lowongan manual sampai ke website. Sumber luar dimatikan di sana, supaya push tidak menambah request ke mereka. Test Go berjalan dengan `-race`, yang mendeteksi goroutine yang berebut data yang sama.

## Sumber data

Hanya memakai sumber yang memang terbuka (API/RSS publik dan halaman karier publik), dengan mengikuti ketentuan pemakaian masing-masing. Setiap lowongan di website menyebut sumbernya dan menautkan ke halaman aslinya.

| Sumber | Akses | Frekuensi | Ketentuan yang diikuti |
|---|---|---|---|
| [Remotive](https://remotive.com) | API publik `remotive.com/api/remote-jobs` | Maks. 4× sehari (interval 6 jam) | Menautkan ke URL Remotive dan menyebut Remotive sebagai sumber; lowongan tidak ditampilkan di balik pendaftaran/email; data API tertunda 24 jam; **tidak diikutkan di email alert** (lihat catatan di bawah) |
| [Himalayas](https://himalayas.app/api) | API pencarian publik `himalayas.app/jobs/api/search`, hanya lowongan entry-level yang terbuka untuk Indonesia; tanpa API key | Maks. 4× sehari, sekitar 7 request per fetch dengan jeda 1,5 detik | [Ketentuan API](https://himalayas.app/terms#api) (pasal 113) mengizinkan lowongan ditampilkan di papan lowongan sendiri: tautan lamar memakai `applicationLink` tanpa diubah, Himalayas disebut sebagai sumber dengan tautan, lowongan tidak diteruskan ke pihak lain (termasuk lewat feed atau data terstruktur `JobPosting`), dan lowongan kedaluwarsa ditutup; **tidak diikutkan di email alert** karena ketentuannya tidak membahas email |
| Halaman karier perusahaan di [Greenhouse](https://docs.greenhouse.io/job-board.html) | Job Board API publik `boards-api.greenhouse.io/v1/boards/{board}/jobs` | Maks. 4× sehari per perusahaan | Dokumentasi tidak mencantumkan batas angka ("may be rate limited") maupun ketentuan pemakaian untuk endpoint baca; frekuensi sengaja dibuat rendah dan setiap lowongan menautkan ke halaman resmi perusahaan |
| Halaman karier perusahaan di [Workable](https://help.workable.com/hc/en-us/articles/115012771647) | Endpoint publik yang didokumentasikan `www.workable.com/api/accounts/{akun}` (dialihkan ke `apply.workable.com/api/v1/widget/accounts/{akun}`) | Maks. 4× sehari per perusahaan | Dokumentasi menyebutnya untuk membuat halaman karier; tidak ada batas angka, dan ketentuan Workable tidak mengatur pihak ketiga; frekuensi rendah dan setiap lowongan menautkan ke halaman resmi perusahaan |
| Halaman karier perusahaan di [SmartRecruiters](https://developers.smartrecruiters.com/docs/posting-api) | Posting API publik `api.smartrecruiters.com/v1/companies/{perusahaan}/postings` (daftar, 100 per halaman) dan detail per lowongan; tanpa API key untuk posting publik | Maks. 4× sehari per perusahaan; detail hanya diambil untuk lowongan IT, dengan jeda antar-request (batas resmi 10 request/detik) | Dokumentasi ditujukan untuk situs karier perusahaan sendiri dan tidak membahas pemakaian pihak ketiga, jadi diperlakukan seperti Greenhouse: hanya ringkasan deskripsi dan tautan ke halaman asli |
| Halaman karier perusahaan di [Lever](https://github.com/lever/postings-api) | Postings API publik `api.lever.co/v0/postings/{site}?mode=json` (nama site peka huruf besar/kecil) | Maks. 4× sehari per perusahaan | README resminya menyatakan posting yang dipublikasikan bisa dilihat publik dan boleh diambil pihak ketiga; tetap hanya ringkasan deskripsi dan tautan ke halaman asli. API ini tidak memuat nama perusahaan, jadi yang dipakai adalah nama di tabel `sources` |
| Input manual | Tabel `manual_listings`, diisi admin di website dan dibaca fetcher dari database yang sama | Setiap fetcher berjalan (bawaan: 1 jam) | Deskripsi ditulis sebagai ringkasan sendiri, bukan salinan dari situs lowongan lain, dengan tautan ke pengumuman asli; lowongan ditutup setelah tanggal terakhirnya lewat |

Hanya kategori terkait IT yang diambil dari Remotive. Dari Himalayas dan halaman karier perusahaan, yang diambil hanya posisi IT berdasarkan judulnya (developer, engineer, data, QA, DevOps/SRE, dan sejenisnya), karena satu board berisi semua divisi.

Satu adapter Greenhouse, Workable, SmartRecruiters, atau Lever melayani banyak perusahaan. Kolom `adapter` di tabel `sources` menentukan kode mana yang membaca sumber itu, dan kolom `board` menentukan perusahaannya. Menambah perusahaan yang memakai Greenhouse atau Workable cukup dengan menambah baris di `SourceSeeder` (atau tabel `sources`), tanpa mengubah kode Go. Cek dulu board-nya dengan request nyata ke endpoint di atas.

**Catatan Remotive.** Halaman API Remotive mengundang pemakaian data, tetapi [Terms of Use](https://remotive.com/terms-of-use) situsnya melarang akses otomatis dan meneruskan konten lewat email. Karena itu lowongan yang hanya berasal dari Remotive tidak pernah dikirim lewat email alert (`allow_email = false`), dan **izin tertulis dari Remotive perlu diminta sebelum website ini dipublikasikan**.

Email alert hanya berisi judul, perusahaan, lokasi, dan tautan ke halaman lowongan, tanpa deskripsi.

Perusahaan yang saat ini diambil: StraitsX dan Xendit (Greenhouse); Ajaib, Techconnect.id, Amartha, dan Funding Societies | Modalku (Workable); Cermati, Alodokter, BukuWarung, Stockbit, JULO, dan Dekoruma (SmartRecruiters); GoTo Group (Lever). Techconnect.id adalah agensi penyalur tenaga kerja, jadi lowongannya untuk perusahaan klien. Papan Funding Societies juga memuat lowongan di Singapura, Malaysia, dan Thailand.

## Batasan

- Sumber terbuka didominasi lowongan remote/internasional, sehingga lowongan lokal (misalnya Palembang) masih terbatas dan bergantung pada input manual.
- Filter posisi IT berdasarkan judul bisa salah. Judul yang mengandung kata non-IT (product manager, sales, marketing, recruiter, technician, dan sejenisnya) ditolak walaupun ada kata "Engineer" atau "Developer". Akibatnya, posisi IT yang menyebut tim non-IT, misalnya "Data Engineer, Marketing Analytics", ikut tertolak.
- Lowongan yang dibuka di beberapa kantor dihitung satu kota saja di statistik, yaitu kantor yang ditulis paling depan. Kalau tiap kantor punya halaman sendiri, hanya satu yang ditautkan: yang di Indonesia kalau ada.
- Workable hanya memberi tanggal publikasi tanpa jam, sehingga jam yang tampil (07.00 WIB, yaitu tengah malam UTC) tidak bermakna. Workable juga hanya memberi tanda "boleh remote"; lowongan tanpa tanda itu bisa on-site atau hybrid, jadi tipe kerjanya ditampilkan sebagai tidak diketahui.
- Banyak akun Workable perusahaan Indonesia yang dicek mengembalikan nol lowongan lewat endpoint publik, walaupun akunnya ada. Penyebabnya belum diketahui.
- Email alert dikirim *at-least-once*: dalam kasus yang sangat jarang (email sudah terkirim tetapi transaksi database gagal di-commit), retry bisa mengirim email yang sama dua kali. Kebalikannya, email yang hilang, dianggap lebih buruk.
- Statistik masih dihitung dari data yang sedikit (puluhan lowongan, sebagian besar dari beberapa perusahaan) dan hanya dari sumber terbuka, jadi angkanya menggambarkan lowongan yang dikumpulkan, bukan pasar kerja. Tren mingguan baru bermakna setelah fetcher berjalan beberapa minggu.
- Lowongan manual baru tampil, berubah, atau tertutup saat fetcher berjalan berikutnya, jadi bisa tertunda sampai satu jam. Lowongan yang hanya beredar lewat chat tanpa tautan publik belum bisa dimasukkan.
- Himalayas hanya diambil untuk level entry. Pencarian semua level menghasilkan lebih dari 200 posisi IT, sebagian besar mid/senior, dan akan menenggelamkan sumber lain. Label levelnya hanya dipakai kalau judul dan deskripsi tidak menyebut level.
- Tanggal dari Himalayas adalah tanggal terakhir diperbarui, bukan tanggal terbit, jadi lowongan lama bisa tampak baru. Lowongan yang terbuka untuk seluruh dunia tampil dengan lokasi "Worldwide", sehingga tidak muncul saat mencari lokasi "Indonesia".
- Rentang gaji dari Lever (`salaryRange`) belum dibaca: dokumentasinya tidak menyebut format interval-nya dan belum ada contoh data untuk memastikannya.
- Pengalaman minimal dibaca dari penyebutan pertama di deskripsi; kalau syarat utamanya ditulis dengan cara lain, angka yang terbaca bisa kurang tepat (misalnya "Proven years of experience, with at least 2 years managing" terbaca 2 tahun).
- Auto-tagging berbasis pola teks: teknologi yang disebut sebagai "nilai plus" ikut terhitung, dan "Go" di kalimat biasa ("experience with Go and Python") bisa terlewat. Bahasa satu huruf (C, R) sengaja tidak dideteksi. Lowongan yang ditemukan di beberapa sumber memakai tag dari sumber yang terakhir menyimpannya.
- Pengalaman dibaca otomatis dari judul dan deskripsi, dan sekitar satu dari sembilan lowongan tidak menyebutnya. Lowongan itu tidak masuk grafik, tetapi bisa dibuka lewat tautannya sendiri. Alert "0 tahun" juga tidak mengirimnya; untuk itu perlu alert kedua dengan pilihan "Tidak disebut".
- Hanya satu teknologi yang bisa dipilih sekaligus, baik di daftar maupun di alert. "Laravel atau PHP" butuh dua alert, dan lowongan yang cocok dengan keduanya muncul di dua bagian email.
- Pencarian mencocokkan awal kata ("lara" menemukan "Laravel"), bukan bagian tengahnya ("script" tidak menemukan "JavaScript"), dan salah ketik tidak dikoreksi. Kata yang sangat pendek harus sama persis, jadi "go" tidak menemukan "Golang". "C++" dan "C#" sama-sama terbaca sebagai "c". Untuk teknologi, filter tag lebih tepat. Pencarian di deskripsi tidak bisa disimpan sebagai alert.

## Roadmap

- [x] **Tahap 1:** adapter sumber + scheduler, normalisasi + deduplikasi, halaman daftar lowongan dengan pencarian dan filter
  - 3 jenis adapter (Remotive, Greenhouse, Workable) untuk 6 sumber, diambil paralel dengan jadwal per sumber
  - Lowongan yang hilang dari sumbernya ditutup otomatis, dan dibuka lagi kalau muncul kembali
- [x] **Tahap 2:** akun pengguna, preferensi, bookmark + tracker lamaran, email notifikasi harian
  - Akun dengan Laravel Fortify: daftar, masuk, reset password, verifikasi email
  - Alert sebagai preferensi (pencarian tersimpan), maksimal 10 per pengguna, dijaga Policy
  - Tracker lamaran dengan 5 status dan catatan, penyimpanan idempoten
  - Email ringkasan harian lewat scheduler + queue, tanpa pengiriman ganda, hanya ke email terverifikasi
- [x] **Tahap 3:** auto-tagging stack, halaman statistik, health dashboard sumber, benchmark fetch paralel vs berurutan
  - Auto-tagging 45 teknologi di normalizer Go, dengan test untuk nama yang juga kata biasa (Go, Swift, Rails) dan batas 15 tag untuk daftar tempelan
  - `/stats`: skill paling dicari menurut jumlah perusahaan, lowongan per kota, tren mingguan dalam WIB
  - `/status`: kesehatan setiap sumber; error diklasifikasikan di Go dengan `errors.Is`/`errors.As`, publik hanya melihat jenisnya
  - Benchmark: 24 sumber selesai dalam 0,33 detik secara paralel, dibanding 3,24 detik berurutan
- [x] **Setelah Tahap 3:** filter teknologi di daftar dan alert, full-text search, pencarian menurut pengalaman, desain ulang
