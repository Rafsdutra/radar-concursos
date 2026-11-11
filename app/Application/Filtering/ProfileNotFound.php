<?php

declare(strict_types=1);

namespace App\Application\Filtering;

use App\Application\Exceptions\NotFound;

/** O perfil não existe para este usuário (não revela que existe para outro). */
final class ProfileNotFound extends NotFound {}
