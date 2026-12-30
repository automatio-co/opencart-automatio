<?php

declare(strict_types=1);

namespace Automatio;

/**
 * A refused or failed call. The message is a sentence for the person who made it:
 * what was refused and, when Automatio says so, what fixes it.
 */
class AutomatioException extends \RuntimeException
{
    /** @var int */
    private $status;

    /** @var string */
    private $reason;

    public function __construct(string $message, int $status = 0, string $reason = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
        $this->status = $status;
        $this->reason = $reason;
    }

    /** The HTTP status, or 0 when no answer came back. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** Automatio's fixed word for the reason, when there is one. */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * False when it is unknown whether Automatio got the request. Starting a task again
     * with the same idempotency key is then safe and returns the same task.
     */
    public function wasRefused(): bool
    {
        return $this->status >= 400 && $this->status < 500;
    }
}
