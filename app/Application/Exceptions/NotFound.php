<?php

declare(strict_types=1);

namespace App\Application\Exceptions;

use RuntimeException;

/** O recurso não existe para quem pediu (não revela se existe para outro usuário). */
class NotFound extends RuntimeException {}
