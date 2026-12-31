<?php

namespace App\Exceptions;

use RuntimeException;

/** Trying again cannot help: no credit, wrong key, a refused request. */
class PermanentAiException extends RuntimeException {}
