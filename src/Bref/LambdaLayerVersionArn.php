<?php

namespace Bangpound\Bref\Bridge\Bref;

use Aws\Arn\Arn;
use Aws\Arn\ArnInterface;

/**
 * @phpstan-consistent-constructor withResourceVersion() builds copies via new static($data)
 */
class LambdaLayerVersionArn extends Arn implements ArnInterface
{
    use ResourceTypeIdAndVersionTrait;

    /**
     * @param string $string
     * @return array<string, string|null>
     */
    public static function parse($string): array
    {
        $data = parent::parse($string);
        return self::parseResourceTypeIdAndVersion($data);
    }

    public function __toString(): string
    {
        if (!isset($this->string)) {
            $this->data['resource'] = implode(':', [
                $this->getResourceType(),
                $this->getResourceId(),
                $this->getResourceVersion(),
            ]);

            $this->string = parent::__toString();
        }

        return $this->string;
    }
}
