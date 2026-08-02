<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Transport\Exceptions;

final class TransportNotConnectedException extends ConnectionException
{
    protected $message = 'The printer transport is not connected.';
}