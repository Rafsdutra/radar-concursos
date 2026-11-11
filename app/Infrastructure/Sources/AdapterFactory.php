<?php

declare(strict_types=1);

namespace App\Infrastructure\Sources;

use App\Application\Collection\Contracts\AdapterResolver;
use App\Application\Collection\Contracts\SourceAdapter;
use App\Application\Collection\Exceptions\SourceException;
use App\Models\Source;
use Illuminate\Contracts\Container\Container;

/** Resolve o adapter (classe configurada na fonte) pelo container, com a config mesclada. */
final readonly class AdapterFactory implements AdapterResolver
{
    public function __construct(private Container $container) {}

    public function supports(Source $source): bool
    {
        return class_exists($source->adapter_class) && is_subclass_of($source->adapter_class, SourceAdapter::class);
    }

    public function for(Source $source, array $overrides = []): SourceAdapter
    {
        $class = $source->adapter_class;
        if (! $this->supports($source)) {
            throw new SourceException("Adapter não implementado: {$class}");
        }

        $config = array_replace($source->config, array_filter($overrides, static fn($v) => $v !== null && $v !== []));

        /** @var SourceAdapter */
        return $this->container->make($class, ['source' => $source, 'config' => $config]);
    }
}
