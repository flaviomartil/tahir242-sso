<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An HTTP error whose message is written for users and may be shown on the
 * error page, for example:
 *
 *     throw new ShownToUserHttpException(403, 'This ticket belongs to another department.');
 *
 * Only this exception's message is shown. Plain abort() calls and framework
 * exceptions (missing routes or records, policy denials, throttling) keep the
 * default error text, so their technical messages never reach users.
 */
class ShownToUserHttpException extends HttpException {}
