<?php

declare(strict_types=1);

namespace App\Application\Collection\Exceptions;

/** robots.txt proíbe a URL: a fonte deve ser desativada, não retentada. */
class RobotsDisallowedException extends SourceException {}
