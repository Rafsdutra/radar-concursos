<?php

declare(strict_types=1);

namespace App\Application\Collection\Exceptions;

use RuntimeException;

/** O item da listagem não descreve um concurso de interesse (ex.: convocação, homologação). */
class SkipItemException extends RuntimeException {}
