<?php

namespace App\Payments;

use RuntimeException;

/** No address Safaricom could call back on, so no payment may start. */
class NoPublicUrl extends RuntimeException {}
