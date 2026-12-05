<?php

declare(strict_types=1);

namespace Tau\Facades;

use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tau\StreamRenderer;

/**
 * @method static StreamedResponse render(array<string, mixed> $props)
 */
final class Tau extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return StreamRenderer::class;
    }
}
