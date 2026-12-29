<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold">📜 Syarat Penulis</h1>
        <p class="mt-1 text-sm text-slate-500">Berlaku untuk penulis yang karyanya dijual di bukudigi.com. Versi {{ \App\Models\Author::TERMS_VERSION }}.</p>
    </x-slot>

    <div class="mx-auto max-w-3xl px-4 py-8">
        @if (session('status'))
            <div class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ session('status') }}</div>
        @endif

        <div class="card p-6 prose prose-slate max-w-none prose-h2:text-lg prose-h2:font-bold">
            <h2>1. Pernyataan dan Tanggung Jawab Penulis</h2>
            <p><strong>Penulis bertanggung jawab sepenuhnya atas setiap karya yang dikirim ke bukudigi.com.</strong> Dengan mengirim karya, Penulis menyatakan dan menjamin bahwa:</p>
            <ul>
                <li>Penulis adalah pemilik sah hak cipta karya, atau sudah memperoleh semua izin yang diperlukan;</li>
                <li>Karya (isi, judul, sampul, gambar, dan font) tidak melanggar hak cipta, merek, privasi, atau hak hukum pihak lain;</li>
                <li>Karya bukan hasil plagiat, pembajakan, atau salinan tidak sah;</li>
                <li>Isi karya tidak termasuk konten yang dilarang di bagian 2;</li>
                <li>Data identitas dan rekening yang diberikan benar;</li>
                <li>Bila karya dibuat dengan bantuan AI, Penulis menyatakannya dengan jujur saat upload.</li>
            </ul>
            <p>Semua klaim, gugatan, kerugian, dan biaya hukum yang timbul karena karya Penulis <strong>menjadi tanggung jawab Penulis</strong>, dan Penulis membebaskan serta mengganti rugi pengelola bukudigi.com atasnya.</p>

            <h2>2. Konten yang Dilarang</h2>
            <ul>
                <li>Pornografi, eksploitasi seksual, atau konten cabul;</li>
                <li>Ujaran kebencian, diskriminasi SARA, hasutan kekerasan;</li>
                <li>Penipuan, skema piramida, atau ajakan cepat kaya;</li>
                <li>Petunjuk pembuatan senjata, bahan peledak, atau narkoba;</li>
                <li>Data pribadi orang lain tanpa izin;</li>
                <li>Klaim kesehatan tanpa dasar yang bisa membahayakan;</li>
                <li>Materi lain yang melanggar hukum Indonesia.</li>
            </ul>

            <h2>3. Hak Cipta dan Izin</h2>
            <p>Hak cipta karya tetap milik Penulis. Penulis memberi bukudigi.com izin non-eksklusif untuk menyimpan, menampilkan sampul, deskripsi, dan preview, mempromosikan, serta menjual salinan digital ber-watermark kepada pembeli. Izin berakhir saat karya diarsipkan; pembeli yang sudah membayar tetap berhak mengunduh.</p>

            <h2>4. Moderasi dan Penurunan Karya</h2>
            <p>Setiap karya diperiksa sebelum tayang. Pengelola berhak menolak, meminta revisi, atau menurunkan karya, termasuk saat ada laporan pelanggaran. Pelanggaran serius dapat berakibat penutupan akun, penahanan royalti dari karya terkait, dan pelaporan ke pihak berwenang.</p>

            <h2>5. Royalti dan Pembayaran</h2>
            <ul>
                <li>Penulis menerima <strong>80%</strong> dari nilai penjualan yang dibayar pembeli, atau <strong>70%</strong> bila penjualan berasal dari link affiliate;</li>
                <li>Royalti dibayar dalam Rupiah ke rekening Penulis setiap tanggal 5, setelah masa tunggu 7 hari, dengan saldo minimum Rp 100.000;</li>
                <li>Dipotong PPh sesuai ketentuan yang berlaku dan biaya transfer Rp 3.250; rinciannya ada di slip pembayaran;</li>
                <li>Royalti dari transaksi yang dikembalikan (refund) atau bersengketa tidak dibayarkan.</li>
            </ul>

            <h2>6. Perubahan</h2>
            <p>Syarat ini dapat diperbarui. Bila berubah, Penulis diminta menyetujui versi baru sebelum mengirim karya lagi.</p>
        </div>

        @if($author->hasAcceptedTerms())
            <div class="mt-6 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">
                ✓ Kamu sudah menyetujui versi ini pada {{ $author->terms_accepted_at->translatedFormat('d F Y, H:i') }}.
            </div>
        @else
            <form method="POST" action="{{ route('author.terms.accept') }}" class="card mt-6 p-6">
                @csrf
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="agree" value="1" required class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span>Saya sudah membaca dan menyetujui Syarat Penulis, dan <strong>bertanggung jawab sepenuhnya atas karya yang saya kirim ke bukudigi.com</strong>.</span>
                </label>
                <button type="submit" class="btn-primary mt-4 w-full !py-3">Setuju</button>
            </form>
        @endif

        <a href="{{ route('author.dashboard') }}" class="btn-outline mt-4 w-full !py-3">Kembali ke Dashboard</a>
    </div>
</x-app-layout>
