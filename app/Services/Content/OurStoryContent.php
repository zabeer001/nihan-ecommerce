<?php

namespace App\Services\Content;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OurStoryContent
{
    public static function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'quote' => 'present|nullable|string|max:10000',
            'body' => 'required|string|max:100000',
            'meta_title' => 'present|nullable|string|max:255',
            'meta_description' => 'present|nullable|string|max:1000',
            'is_published' => 'required|boolean',
        ];
    }

    public function read(): array
    {
        $path = config('content.our_story_path');
        $raw = File::get(File::exists($path) ? $path : resource_path('content/our-story.json'));
        $content = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($content) || Validator::make($content, self::rules())->fails()) {
            throw new RuntimeException('The Our Story content file is invalid.');
        }

        return [...$this->clean($content), 'version' => hash('sha256', $raw)];
    }

    public function save(array $data, string $version): array
    {
        $path = config('content.our_story_path');
        File::ensureDirectoryExists(dirname($path));
        $lock = fopen($path.'.lock', 'c');
        if ($lock === false) throw new RuntimeException('Could not open the content lock.');

        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock the content file.');
            abort_unless(hash_equals($this->read()['version'], $version), 409,
                'This page was changed by another editor. Reload the latest content before saving.');
            $content = $this->clean($data);
            if (trim(html_entity_decode(strip_tags($content['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                throw ValidationException::withMessages(['body' => 'Please enter your story content.']);
            }
            File::replace($path, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", 0640);

            return $this->read();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function clean(array $data): array
    {
        return [
            'title' => $data['title'],
            'quote' => $this->html($data['quote'] ?? '', inline: true),
            'body' => $this->html($data['body']),
            'meta_title' => $data['meta_title'],
            'meta_description' => $data['meta_description'],
            'is_published' => (bool) $data['is_published'],
        ];
    }

    private function html(string $html, bool $inline = false): string
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $allowed = $inline ? ['em', 'strong', 'b', 'i', 'br']
            : ['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'a', 'hr', 'pre', 'code'];
        $walk = function (DOMNode $parent) use (&$walk, $allowed) {
            foreach (iterator_to_array($parent->childNodes) as $node) {
                if ($node instanceof DOMElement) {
                    $tag = strtolower($node->tagName);
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'], true)) {
                        $parent->removeChild($node);
                        continue;
                    }
                    $href = $tag === 'a' ? $node->getAttribute('href') : '';
                    foreach (iterator_to_array($node->attributes) as $attribute) $node->removeAttributeNode($attribute);
                    if ($tag === 'a' && preg_match('~^(https?://|mailto:|/(?!/)|\#)~i', $href)
                        && !preg_match('/[\x00-\x20]/', $href)) $node->setAttribute('href', $href);
                    $walk($node);
                    if (!in_array($tag, $allowed, true)) {
                        while ($node->firstChild) $parent->insertBefore($node->firstChild, $node);
                        $parent->removeChild($node);
                    }
                } elseif ($node->nodeType !== XML_TEXT_NODE) $parent->removeChild($node);
            }
        };
        $root = $document->getElementsByTagName('body')->item(0);
        $walk($root);
        $output = '';
        foreach ($root->childNodes as $node) $output .= $document->saveHTML($node);
        // The parser's outer container is not part of the saved content.
        return $inline ? $output : preg_replace('~^<div>(.*)</div>$~s', '$1', $output);
    }
}
