<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The XML is not a CFDI the printed version can be made from. The message is written for the person who uploaded
 * the file (es-MX), so it can be shown as it is.
 */
class InvalidCfdiException extends RuntimeException {}
