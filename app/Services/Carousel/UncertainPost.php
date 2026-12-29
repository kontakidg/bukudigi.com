<?php

namespace App\Services\Carousel;

use RuntimeException;

/** Perintah tayang sudah dikirim tapi hasilnya tidak pasti: jangan diulang otomatis. */
class UncertainPost extends RuntimeException {}
