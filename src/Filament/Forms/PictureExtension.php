<?php

declare(strict_types=1);

namespace Mediator\Filament\Forms;

use Filament\Forms\Components\RichEditor\TipTapExtensions\ImageExtension;

class PictureExtension extends ImageExtension
{
    /**
     * @return array<string, array<mixed>>
     */
    public function addAttributes(): array
    {
        $attributes = parent::addAttributes();

        foreach (['width', 'height'] as $side) {
            $attributes[$side]['renderHTML'] = fn ($node): array => [
                $side => $this->pixels($node->{$side} ?? null),
            ];
        }

        $attributes['mediaId'] = [
            'parseHTML' => fn ($DOMNode) => preg_match('/^\d+$/', $DOMNode->getAttribute('data-media-id')) === 1
                ? $DOMNode->getAttribute('data-media-id')
                : null,
            'renderHTML' => fn ($node): array => [
                'data-media-id' => preg_match('/^\d+$/', (string) ($node->mediaId ?? '')) === 1 ? $node->mediaId : null,
            ],
        ];

        $attributes['src']['renderHTML'] = fn ($node): array => [
            'src' => $this->current($node->src ?? null, $node->mediaId ?? null),
        ];

        return $attributes;
    }

    private function current(mixed $src, mixed $id): mixed
    {
        if (! is_string($src) || preg_match('/^\d+$/', (string) $id) !== 1) {
            return $src;
        }

        $file = MediaImagePlugin::file((int) $id);

        return MediaImagePlugin::claims($src, $file) ? $file->url : $src;
    }

    private function pixels(mixed $value): ?string
    {
        $length = $this->sanitizeStyleLength($value);

        if ($length === null) {
            return null;
        }

        return preg_match('/^(\d+)(?:\.\d+)?(?:px)?$/i', $length, $sides) === 1
            ? $sides[1]
            : null;
    }
}
