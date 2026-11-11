<?php

declare(strict_types=1);

namespace App\Application\Exceptions;

use DomainException;

/** Regra de negócio violada; a mensagem é apresentável ao usuário. */
final class BusinessRuleViolation extends DomainException {}
