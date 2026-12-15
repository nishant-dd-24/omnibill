<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Http;

use RuntimeException;

class UnsafeWebhookUrl extends RuntimeException {}
