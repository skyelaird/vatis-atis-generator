<?php

declare(strict_types=1);

namespace AtisGenerator;

/** A bad or unanswerable request; the message is safe to show to the caller. */
final class RequestError extends \RuntimeException
{
    public function __construct(string $message, private int $status = 400)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
