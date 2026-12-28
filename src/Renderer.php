<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

final class Renderer
{
    public function render(array $rule, array $values, string $locale): array
    {
        $messages = $rule['messages'];
        if (! isset($messages[$locale])) {
            $locale = array_key_first($messages);
        }
        $message = $messages[$locale];
        $tags = [];
        $escaped = [];
        foreach ($values as $field => $value) {
            $tag = '{'.$field.'}';
            $tags[$tag] = is_bool($value) ? ($value ? ($locale === 'id' ? 'Ya' : 'Yes') : ($locale === 'id' ? 'Tidak' : 'No')) : (string) $value;
            $escaped[$tag] = e($tags[$tag]);
        }
        $subject = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', strtr($message['subject'], $tags)));
        if ($subject === '' || strlen($subject) > 990) {
            throw new \InvalidArgumentException('Invalid subject.');
        }
        $body = RichText::clean($message['body']);
        $safeBody = strtr($body, $escaped);
        $heading = strtr($message['heading'], $tags);
        $preheader = strtr($message['preheader'], $tags);
        $brand = app(Context::class)->brand();

        return [$subject, view('sunrice-notifications::message', compact('heading', 'preheader', 'safeBody', 'brand', 'locale'))->render()];
    }
}
