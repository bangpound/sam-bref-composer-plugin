<?php

namespace Bangpound\Bref\Bridge\Test\Bref;

use Bangpound\Bref\Bridge\Bref\ResourceTypeIdAndVersionTrait;

/**
 * Minimal host for ResourceTypeIdAndVersionTrait.
 */
final class ResourceTypeIdAndVersionFixture
{
    use ResourceTypeIdAndVersionTrait;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(public array $data = []) {}
}
