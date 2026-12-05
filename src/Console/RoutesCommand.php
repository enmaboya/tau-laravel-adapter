<?php

declare(strict_types=1);

namespace Tau\Console;

use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use Symfony\Component\Console\Output\OutputInterface;

final class RoutesCommand extends Command
{
    protected $signature = 'tau:routes {--json : Output the route list as JSON}';

    protected $description = 'List the registered Tau routes';

    public function handle(Router $router): int
    {
        $routes = [];

        foreach ($router->getRoutes() as $route) {
            $component = $route->getAction('tau');

            if ($component === null) {
                continue;
            }

            if ($route->methods() !== ['GET', 'HEAD'] || $route->getDomain() !== null || $route->wheres !== []) {
                $this->error("Unsupported Tau route [{$route->uri()}]. Use GET with an unconstrained path.");

                return self::FAILURE;
            }

            $routes[] = [
                'name' => $route->getName(),
                'uri' => '/'.ltrim($route->uri(), '/'),
                'component' => $component,
                'methods' => $route->methods(),
            ];
        }

        if ($this->option('json')) {
            $json = json_encode(['routes' => $routes], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $this->output->writeln($json, OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }

        $rows = array_map(static fn (array $route): array => [
            implode('|', $route['methods']),
            $route['uri'],
            $route['name'] ?? '',
            $route['component'],
        ], $routes);

        $this->table(['Method', 'URI', 'Name', 'Component'], $rows);

        return self::SUCCESS;
    }
}
