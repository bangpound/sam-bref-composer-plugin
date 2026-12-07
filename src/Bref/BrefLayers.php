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
     * @throws \UnexpectedValueException when layers.json does not map layers to regions to versions
     */
    public static function load(string $brefInstallPath): array
    {
        $file = $brefInstallPath . '/layers.json';
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new \RuntimeException(sprintf('Cannot read Bref layer versions from "%s".', $file));
        }

        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw self::malformed($file, 'expected an object of layers');
        }

        $layers = [];
        foreach ($decoded as $layer => $regions) {
            if (!is_string($layer) || !is_array($regions)) {
                throw self::malformed($file, sprintf('expected layer "%s" to map regions to versions', $layer));
            }
            foreach ($regions as $region => $version) {
                if (!is_string($region) || !(is_int($version) || is_string($version))) {
                    throw self::malformed($file, sprintf('expected a version for layer "%s" in region "%s"', $layer, $region));
                }
                $layers[$layer][$region] = (string) $version;
            }
        }

        return $layers;
    }

    private static function malformed(string $file, string $reason): \UnexpectedValueException
    {
        return new \UnexpectedValueException(sprintf('Unexpected structure in "%s": %s.', $file, $reason));
    }
}
