<?php

namespace App\Services\Seo;

class HtmlSanitizerService
{
    public const PROFILE_DEFAULT = 'default';

    public const PROFILE_SYSTEM_LOG = 'system_log';

    /** @var list<string> */
    private const DEFAULT_TAGS = [
        'h2', 'h3', 'p', 'br', 'strong', 'em', 'ul', 'ol', 'li',
        'blockquote', 'a', 'img', 'code', 'pre', 'table', 'thead',
        'tbody', 'tr', 'th', 'td',
    ];

    /** @var list<string> */
    private const SYSTEM_LOG_EXTRA_TAGS = [
        'section', 'div', 'span', 'time', 'dl', 'dt', 'dd', 'hr', 'h4',
    ];

    /** @var array<string, list<string>> */
    private const ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'th' => ['colspan', 'rowspan'],
        'td' => ['colspan', 'rowspan'],
        'time' => ['datetime'],
    ];

    /** @var list<string> */
    private const SYSTEM_LOG_GLOBAL_ATTRIBUTES = [
        'id',
        'class',
        'datetime',
        'data-sab-update-log-date',
    ];

    public function stripDangerous(string $html): string
    {
        return $this->sanitize($html, self::PROFILE_SYSTEM_LOG);
    }

    public function sanitize(string $html, string $profile = self::PROFILE_DEFAULT): string
    {
        $allowedTags = $profile === self::PROFILE_SYSTEM_LOG
            ? array_merge(self::DEFAULT_TAGS, self::SYSTEM_LOG_EXTRA_TAGS)
            : self::DEFAULT_TAGS;

        $html = preg_replace(
            '#<(script|style|iframe|object|embed|form|button|svg|math|noscript|template)[^>]*>.*?</\1>#is',
            '',
            $html
        ) ?? '';
        $html = preg_replace(
            '#</?(script|style|iframe|object|embed|form|button|svg|math|noscript|template|input|meta|link|base)\b[^>]*>#is',
            '',
            $html
        ) ?? '';

        $allowedTagsSpec = '<'.implode('><', $allowedTags).'>';
        $html = strip_tags($html, $allowedTagsSpec);
        if (trim($html) === '') {
            return '';
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div data-sanitizer-root="1">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;
        if ($root instanceof \DOMElement) {
            foreach (iterator_to_array($root->childNodes) as $child) {
                $this->cleanNode($child, $allowedTags, $profile);
            }
        }

        $result = '';
        foreach ($root?->childNodes ?? [] as $child) {
            $result .= $document->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * @param  list<string>  $allowedTags
     */
    private function cleanNode(\DOMNode $node, array $allowedTags, string $profile): void
    {
        if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
            $node->parentNode?->removeChild($node);

            return;
        }

        if ($node instanceof \DOMElement) {
            $tag = strtolower($node->tagName);
            if (! in_array($tag, $allowedTags, true)) {
                $parent = $node->parentNode;
                if ($parent !== null) {
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'button', 'input', 'meta', 'link', 'base'], true)) {
                        $parent->removeChild($node);

                        return;
                    }
                    foreach (iterator_to_array($node->childNodes) as $child) {
                        $this->cleanNode($child, $allowedTags, $profile);
                        if ($child->parentNode === $node) {
                            $parent->insertBefore($child, $node);
                        }
                    }
                    $parent->removeChild($node);
                }

                return;
            }

            $allowed = self::ALLOWED_ATTRIBUTES[$tag] ?? [];
            if ($profile === self::PROFILE_SYSTEM_LOG) {
                $allowed = array_values(array_unique(array_merge($allowed, self::SYSTEM_LOG_GLOBAL_ATTRIBUTES)));
            }

            $remove = [];
            $rewrite = [];

            foreach ($node->attributes as $attribute) {
                $name = strtolower($attribute->name);
                if (! in_array($name, $allowed, true) || str_starts_with($name, 'on')) {
                    $remove[] = $attribute->name;

                    continue;
                }

                if ($name === 'href') {
                    $normalized = $this->normalizeUrl($attribute->value);
                    if (! $this->isSafeUrl($normalized)) {
                        $remove[] = $attribute->name;
                    } elseif ($normalized !== $attribute->value) {
                        $rewrite['href'] = $normalized;
                    }
                }

                if ($name === 'src') {
                    $normalized = $this->normalizeUrl($attribute->value);
                    if (! $this->isSafeImageUrl($normalized)) {
                        $remove[] = $attribute->name;
                    } elseif ($normalized !== $attribute->value) {
                        $rewrite['src'] = $normalized;
                    }
                }
            }

            foreach ($remove as $name) {
                $node->removeAttribute($name);
            }

            foreach ($rewrite as $name => $value) {
                $node->setAttribute($name, $value);
            }

            if ($tag === 'a') {
                $href = $node->getAttribute('href');
                if ($href !== '' && preg_match('#^https?://#i', $href) === 1) {
                    $node->setAttribute('target', '_blank');
                    $node->setAttribute('rel', 'nofollow noopener noreferrer');
                } else {
                    $node->removeAttribute('target');
                    if ($href === '') {
                        $node->removeAttribute('rel');
                    }
                }
            }
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->cleanNode($child, $allowedTags, $profile);
        }
    }

    private function normalizeUrl(string $url): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', '', $url) ?? '';

        return trim($cleaned);
    }

    private function isSafeImageUrl(string $url): bool
    {
        $normalized = $this->normalizeUrl($url);
        if ($normalized === '') {
            return false;
        }

        if (str_starts_with($normalized, '/') && ! str_starts_with($normalized, '//')) {
            return true;
        }

        return preg_match('#^https://#i', $normalized) === 1;
    }

    private function isSafeUrl(string $url): bool
    {
        $normalized = $this->normalizeUrl($url);
        if ($normalized === '') {
            return false;
        }

        if (
            (str_starts_with($normalized, '/') && ! str_starts_with($normalized, '//'))
            || str_starts_with($normalized, '#')
        ) {
            return true;
        }

        return preg_match('#^https?://#i', $normalized) === 1;
    }
}
