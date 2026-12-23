<?php

namespace App\Services\Planning;

use RuntimeException;

/** Ends an attempt that may no longer save a result. The message is the reason code. */
final class GenerationInterrupted extends RuntimeException {}
