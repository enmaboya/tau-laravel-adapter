<?php

declare(strict_types=1);

namespace Tau\Actions;

use Illuminate\Foundation\Vite;

final class ResolveRendererEndpointAction
{
    public function __construct(private readonly Vite $vite) {}

    /**
     * @return array{url: string, assets: ?string}
     */
    public function handle(): array
    {
        $assets = $this->vite->isRunningHot()
            ? trim((string) file_get_contents($this->vite->hotFile()))
            : null;

        return [
            'url' => rtrim($assets ?? config('tau.ssr_url'), '/'),
            'assets' => $assets,
        ];
    }
}
