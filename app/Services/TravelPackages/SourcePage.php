<?php

namespace App\Services\TravelPackages;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/** A parsed source page: scoped XPath queries, clean text and the JSON-LD nodes. */
final class SourcePage
{
    public readonly DOMXPath $xpath;

    /** @var list<array<string, mixed>>|null */
    private ?array $nodes = null;

    public function __construct(string $html)
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->xpath = new DOMXPath($document);
    }

    /** XPath condition for one class name. */
    public static function hasClass(string $class): string
    {
        return 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
    }

    /** @return list<DOMElement> */
    public function all(string $query, ?DOMNode $context = null): array
    {
        return array_values(array_filter(iterator_to_array($this->xpath->query($query, $context)), fn ($node) => $node instanceof DOMElement));
    }

    public function first(string $query, ?DOMNode $context = null): ?DOMElement
    {
        return $this->all($query, $context)[0] ?? null;
    }

    /** Visible text, without screen-reader extras and tooltips. */
    public function text(?DOMNode $node): ?string
    {
        if ($node === null) {
            return null;
        }
        $copy = $node->cloneNode(true);
        foreach (iterator_to_array($this->xpath->query('.//*['.self::hasClass('sr-only').' or '.self::hasClass('fact-note').']', $copy)) as $hidden) {
            $hidden->parentNode?->removeChild($hidden);
        }

        return self::clean($copy->textContent);
    }

    public static function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $value === '' ? null : $value;
    }

    /** The first JSON-LD node of a type. */
    public function node(string $type): ?array
    {
        if ($this->nodes === null) {
            $this->nodes = [];
            foreach ($this->all('//script[@type="application/ld+json"]') as $script) {
                $data = json_decode($script->textContent, true);
                if (is_array($data)) {
                    $found = is_array($data['@graph'] ?? null) ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);
                    array_push($this->nodes, ...array_values(array_filter($found, 'is_array')));
                }
            }
        }
        foreach ($this->nodes as $node) {
            if (in_array($type, (array) ($node['@type'] ?? []), true)) {
                return $node;
            }
        }

        return null;
    }
}
