{{-- Hanya untuk yang datang dari aplikasi baca (?dari=...). Diingat per tab, jadi tetap ada setelah pindah halaman atau membayar. --}}
<script>
(function () {
    var open = {
        web: '/app',
        ios: 'bukudigi://kembali',
        situs: 'intent://kembali#Intent;scheme=bukudigi;package=com.bukudigi.reader.situs;end',
        play: 'intent://kembali#Intent;scheme=bukudigi;package=com.bukudigi.reader;end'
    };
    try {
        var u = new URL(location.href), d = u.searchParams.get('dari');
        if (Object.prototype.hasOwnProperty.call(open, d)) {
            sessionStorage.setItem('bd-dari', d);
            u.searchParams.delete('dari');
            history.replaceState(history.state, '', u.pathname + u.search + u.hash);
        }
        d = sessionStorage.getItem('bd-dari');
        if (!Object.prototype.hasOwnProperty.call(open, d)) return;
        var a = document.createElement('a');
        a.href = open[d];
        a.id = 'kembali-ke-aplikasi';
        a.textContent = '← Kembali ke aplikasi';
        a.style.cssText = 'position:fixed;left:50%;bottom:calc(16px + env(safe-area-inset-bottom));transform:translateX(-50%);z-index:45;display:flex;align-items:center;min-height:48px;padding:0 22px;border-radius:24px;background:#4f46e5;color:#fff;font:600 15px/1.2 system-ui,sans-serif;text-decoration:none;white-space:nowrap;box-shadow:0 6px 20px rgba(15,23,42,.35)';
        document.body.append(a);
        document.body.style.paddingBottom = '80px'; // isi paling bawah tidak tertutup tombol
    } catch (e) { /* penyimpanan diblokir: situs tetap jalan tanpa tombol */ }
})();
</script>