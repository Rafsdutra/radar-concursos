<?php

declare(strict_types=1);

namespace App\Application\Collection\Exceptions;

/**
 * O site respondeu com um desafio anti-bot (ex.: Cloudflare "Just a moment...").
 * Não tentamos contornar: a fonte é desativada com o motivo registrado.
 */
class BlockedByBotProtectionException extends SourceException {}
