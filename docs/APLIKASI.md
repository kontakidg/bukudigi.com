# Aplikasi baca bukudigi (Android, iPhone, web)

Satu kode untuk semuanya: `public/reader-app/`.

| Versi | Alamat / lokasi | Login |
|---|---|---|
| Web (bisa dipasang ke layar utama) | `https://bukudigi.com/app` | sesi situs |
| Android (APK/AAB) | `mobile/android` | token, `routes/api.php` |
| iPhone | `mobile/ios` (butuh Mac) | token, `routes/api.php` |

## Berkas penting

- `store.js` data di perangkat, API, sinkronisasi. `epub.js` membuka & menyaring EPUB. `textview.js` tata halaman.
  `pdf.js` halaman PDF & Mode teks. `reader.js` layar baca. `app.js` layar utama. `ui.js` komponen.
- `public/app-sw.js` mode offline versi web.
- `app/Http/Controllers/ReaderAppController.php`, tes di `tests/Feature/ReaderAppTest.php`.
- `config/reader.php`: pembeli bisa membuka bukunya di aplikasi tanpa batas waktu (bawaan `true`).
  `READER_LIFETIME_ACCESS=false` di `.env` mengembalikannya ke aturan 30 hari / 10 download. Membaca di aplikasi tidak memotong kuota download.

## Urutan rilis

1. Deploy situs dulu (ada migrasi tabel `reading_*` dan `reader_tokens`). APK tidak bisa login sebelum ini.
2. Coba `https://bukudigi.com/app` di HP Android dan iPhone.
3. Pasang APK di HP, coba login email dan login Google.
4. Unggah AAB ke Play Console.

## Membuat APK / AAB

Alat ada di `C:\Users\LEGION\devtools` (Node, JDK 21, Android SDK). Di Git Bash, dari folder `mobile`:

```bash
source env.sh
npm run sync
cd android
./gradlew assembleSitusRelease   # APK untuk dibagikan dari bukudigi.com
./gradlew bundlePlayRelease      # AAB untuk Play Store
```

Hasil `release` baru bisa dipasang setelah keystore rilis di bawah dibuat.

### Dua versi Android

| Versi | ID aplikasi | Tombol beli |
|---|---|---|
| `situs` | `com.bukudigi.reader.situs` | Ada: membuka katalog di browser, bayar lewat situs |
| `play` | `com.bukudigi.reader` | Tidak ada |

Penentunya `flavor.js` (`window.BD_SHOP`). Bawaannya `false`, juga untuk iPhone; hanya
`mobile/android/app/src/situs/assets/public/flavor.js` yang menyalakannya. Jangan unggah versi `situs` ke Play Store.
Karena ID-nya berbeda, keduanya bisa terpasang bersamaan, tetapi tidak saling memperbarui.

Setiap unggahan ke Play Store harus menaikkan `versionCode` di `mobile/android/app/build.gradle`.

### Merilis APK dari situs

Naikkan `versionCode` dan `versionName`, build `assembleSitusRelease`, lalu unggah `app-situs-release.apk` ke server sebagai
`storage/app/aplikasi/bukudigi.apk` (pemilik `www`). Tombol unduh di `/aplikasi` muncul otomatis. Tidak perlu deploy ulang.

Google mewajibkan verifikasi pengembang untuk semua APK secara global pada 2027. Daftarkan `com.bukudigi.reader.situs`
di Android Developer Console (biaya 25 USD, perlu KTP) dengan sidik jari SHA-256 kunci rilis:
`FF:BD:5D:38:FB:3F:5C:21:8B:0F:A0:67:8F:03:63:3B:61:C1:A6:9D:E0:93:1F:60:85:4F:21:48:D8:F1:7E:76`

### Keystore rilis

**Sudah dibuat 2027-01-02:** `mobile/bukudigi.jks` dan `mobile/keystore.properties` (berisi kata sandinya). Cadangkan keduanya.
Bagian di bawah hanya untuk membuat ulang dari nol.

Dibuat sekali, oleh pemilik, lalu dicadangkan di dua tempat. Kalau hilang, aplikasi tidak bisa diperbarui
tanpa mengurus penggantian kunci ke Google.

```bash
keytool -genkeypair -v -keystore bukudigi.jks -alias bukudigi -keyalg RSA -keysize 2048 -validity 10000
```

Lalu buat `mobile/keystore.properties` (tidak masuk git) berisi `storeFile=bukudigi.jks`, `storePassword=`,
`keyAlias=bukudigi`, `keyPassword=`.

## iPhone

Di Mac dengan Xcode: `npm install && node build.mjs && npx cap sync ios && npx cap open ios`, pilih Team, lalu Archive.
`cap sync ios` tidak jalan di Windows (tautan simbolik), jadi `npm run sync` hanya menyiapkan Android.

## Aturan toko aplikasi

- Di versi Play Store dan iPhone sengaja **tidak ada tombol beli buku**. Google dan Apple mewajibkan pembayaran lewat
  sistem mereka untuk konten digital yang dijual di dalam aplikasi. Aplikasi yang hanya membuka buku
  yang sudah dibeli di tempat lain diperbolehkan.
- Alamat kebijakan privasi: `https://bukudigi.com/info/privasi`.
- Peninjau toko butuh akun contoh yang sudah berisi buku.

## Narator, tema, dan tombol kembali

- **Narator** memakai suara sendiri, bukan mesin suara HP: model Supertonic 3 (Open RAIL-M) yang diperkecil ke 8-bit, sekitar 118 MB.
  `voice.js` mengenali bahasa dari isi bab dan mengubah angka menjadi kata. `narator.js` menyiapkan dan memutar suaranya.
  Pilihannya: bahasa (Ikuti buku, Indonesia, English) dan wanita/pria untuk tiap bahasa.
  - **APK**: suara ikut di dalam APK. `NaratorPlugin.java` membuat dan memutarnya, `NaratorService.java` menjaganya saat layar mati.
  - **Web**: `suara/pekerja.js` (ONNX Runtime Web). Pembaca mengunduh sekali, disimpan di cache `bd-suara-1`.
  - **Berkas besar tidak masuk git**: `public/reader-app/suara/*.onnx` dan `*.wasm` diunggah ke server dengan `scp`.
    Cara membuat ulang: `mobile/suara/kecilkan.py`, lalu `pasang.py`. Salinan kerjanya di `C:\Users\LEGION\devtools\suara`.
    Kalau satu berkas berganti, beri nama baru (misalnya `vokoder2.onnx`) dan naikkan nama `daftar2.json`. Pembaca lama hanya mengunduh yang baru.
  - **Jangan ubah vokoder ke hitungan 8-bit**: hasilnya berdesis. Hanya bobotnya yang 8-bit (lihat `kecilkan.py`).
  - **Supaya tidak putus-putus**: hening di ujung kalimat dibuang, 8 kalimat disiapkan di depan, dan mutu dipilih sekali saat mulai.
  - **Mode banyak inti di web**: `READER_ISOLATED=true` di `.env` **dan** nginx mengirim `Cross-Origin-Embedder-Policy: credentialless`
    untuk `/reader-app/` (`/www/server/panel/vhost/nginx/extension/bukudigi.com/reader-app.conf`). Tanpa nginx, pembuka PDF diblokir.
  - Lisensinya mewajibkan `LISENSI.txt` ikut dibagikan dan batasan pemakaian tercantum di Syarat (bagian 9). Jangan dihapus.
- **Tema gelap** adalah bawaan. Pilihan terang, kertas, dan lainnya ada di Setelan dan di tombol Aa.
- **Kembali ke aplikasi**: aplikasi membuka situs dengan `?dari=situs|play|ios|web`, lalu
  `resources/views/partials/kembali-ke-aplikasi.blade.php` menampilkan tombolnya selama tab itu terbuka. Di Android tombolnya memanggil
  `bukudigi://kembali`, jadi hanya bekerja mulai APK 1.1.

## Buku dari HP (mulai APK 1.2)

- `public/reader-app/own.js` menambahkan EPUB dan PDF milik pembaca, maksimal 200 MB per file, juga tanpa akun (mode tamu).
- File, posisi baca, dan sorotannya hanya ada di perangkat. Id-nya negatif; `store.js` tidak pernah menyinkronkan id negatif dan
  tidak menghapusnya saat keluar akun. Yang ikut tersinkron hanya jumlah menit baca per hari.
- EPUB ber-DRM dan PDF berkata sandi ditolak dengan pesan.
- "Pilihan dari bukudigi" di bawah rak memakai `/app/api/tawaran` dan `/api/reader/tawaran`. Hanya tampil di web dan APK situs,
  tidak di versi Play Store dan iPhone (aturan pembayaran toko).
