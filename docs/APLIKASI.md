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
- `config/reader.php`: `READER_LIFETIME_ACCESS=true` di `.env` membuat pembeli bisa mengunduh ulang di aplikasi kapan saja.
  Bawaan `false`, mengikuti aturan toko 30 hari / 10 download. Membaca di aplikasi tidak memotong kuota download.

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

### Keystore rilis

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
