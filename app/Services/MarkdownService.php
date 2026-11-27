<?php

namespace App\Services;

use Illuminate\Support\Str;

class MarkdownService
{
    public function toSafeHtml(string $markdown): string
    {
        return $markdown
            |> trim(...)
            |> (fn (string $text): string => Str::markdown($text, [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ]));
    }
}
