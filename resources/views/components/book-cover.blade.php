@props(['src', 'alt' => ''])

{{-- Sampul tampil utuh di kotak ukuran berapa pun: sisa ruang diisi versi buram dari gambar yang sama.
     Pakai style inline karena public/build tidak memuat kelas object-contain / blur. --}}
<div class="relative h-full w-full overflow-hidden">
    <img src="{{ $src }}" alt="" aria-hidden="true" loading="lazy"
         class="absolute inset-0 h-full w-full object-cover"
         style="filter: blur(16px); transform: scale(1.2); opacity: .6;">
    <img src="{{ $src }}" alt="{{ $alt }}" loading="lazy"
         {{ $attributes->merge(['class' => 'relative h-full w-full']) }}
         style="object-fit: contain;">
</div>
