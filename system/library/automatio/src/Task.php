<?php

declare(strict_types=1);

namespace Automatio;

/** One task of the agent, as it was when it was read. */
final class Task
{
    public const RUNNING = 'running';
    public const AWAITING_INPUT = 'awaiting_input';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    /** @var string */
    public $id;

    /** @var string */
    public $status;

    /** @var string|null The agent's answer in Markdown, once the task has ended. */
    public $result;

    /** @var float */
    public $creditsSpent;

    /** @var array<string, mixed> The whole answer of the API. */
    public $data;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        $this->id = isset($data['jobId']) && is_scalar($data['jobId']) ? (string) $data['jobId'] : '';
        $this->status = isset($data['status']) && is_string($data['status']) ? $data['status'] : self::RUNNING;
        $this->result = isset($data['result']) && is_string($data['result']) ? $data['result'] : null;
        $this->creditsSpent = isset($data['creditsSpent']) && is_numeric($data['creditsSpent']) ? (float) $data['creditsSpent'] : 0.0;
        $this->data = $data;
    }

    /** True once nothing more will happen without a person. */
    public function hasEnded(): bool
    {
        return $this->status !== self::RUNNING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::COMPLETED;
    }

    /** What the agent asks for while the status is `awaiting_input`, or null. */
    public function question(): ?string
    {
        $input = $this->data['awaitingInput']['input'] ?? null;
        if (is_string($input) && $input !== '') {
            return $input;
        }
        if (is_array($input)) {
            foreach (['question', 'plan', 'text', 'message'] as $field) {
                if (isset($input[$field]) && is_string($input[$field]) && $input[$field] !== '') {
                    return $input[$field];
                }
            }
        }
        return null;
    }

    /** True when the answer exists and Automatio keeps it for the owner to read there. */
    public function isWithheld(): bool
    {
        return !empty($this->data['resultWithheld']);
    }
}
