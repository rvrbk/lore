<?php

namespace App\Services\Prospects;

use RuntimeException;

/** The search could not produce candidates; the message says why, for the person who asked. */
class ProspectSearchFailed extends RuntimeException {}
