<?php

namespace Bangpound\Bref\Bridge\Bref;

/**
 * Reads the layer version map that ships with bref/bref.
 */
final class BrefLayers
{
    /**
     * @return array<string, array<string, string>> layer name => region => version
     *
     * @throws \RuntimeException when layers.json cannot be read
     * @throws \JsonException when layers.json is not valid JSON
     */
    public static function load(string $brefInstallPath): array
    {
        $file = $brefInstallPath . '/layers.json';
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new \RuntimeException(sprintf('Cannot read Bref layer versions from "%s".', $file));
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
