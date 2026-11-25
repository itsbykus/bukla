<?php

namespace App\WhatsApp;

use RuntimeException;

/** A Meta error. metaCode 0 = network or 5xx (temporary). */
final class WhatsAppError extends RuntimeException
{
    /** Codes that mean the number can no longer send for this tenant (Doğrulanacak). */
    private const DISCONNECTS = [190, 200, 10, 131031, 133010];

    public function __construct(string $message, public readonly int $metaCode = 0)
    {
        parent::__construct($message);
    }

    public function disconnects(): bool
    {
        return in_array($this->metaCode, self::DISCONNECTS, true);
    }

    /** 132001: the template does not exist (or is not approved) in this language; another channel may still work (Doğrulanacak). */
    public function templateMissing(): bool
    {
        return $this->metaCode === 132001;
    }
}
