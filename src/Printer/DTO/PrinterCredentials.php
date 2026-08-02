<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\DTO;

use InvalidArgumentException;

final readonly class PrinterCredentials
{
    public function __construct(
        public string $host,
        public string $accessCode,
        public string $serialNumber,
    ) {
        if (trim($this->host) === '') {
            throw new InvalidArgumentException('Printer host cannot be empty.');
        }

        if (trim($this->accessCode) === '') {
            throw new InvalidArgumentException('Printer access code cannot be empty.');
        }

        if (trim($this->serialNumber) === '') {
            throw new InvalidArgumentException('Printer serial number cannot be empty.');
        }
    }
}