<?php

namespace App\Assistant;

use RuntimeException;

/** The model provider refused or could not be reached; the job tries once more. */
final class AssistantError extends RuntimeException {}
