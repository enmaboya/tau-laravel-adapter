<?php

declare(strict_types=1);

namespace Tau;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tau\Actions\ProxyServerFunctionAction;

final class ServerFunctionController
{
    public function __invoke(Request $request, ProxyServerFunctionAction $proxyServerFunction): StreamedResponse
    {
        return $proxyServerFunction->handle($request);
    }
}
