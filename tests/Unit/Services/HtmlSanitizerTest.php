<?php

namespace Tests\Unit\Services;

use App\Services\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    private HtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new HtmlSanitizer;
    }

    public function test_preserves_safe_rich_text_markup(): void
    {
        $html = '<p>Olá <strong>mundo</strong>!</p><blockquote>Citação</blockquote><ul><li>Item</li></ul><a href="https://cacaloo.com.br" target="_blank">Link</a>';

        $clean = $this->sanitizer->sanitize($html);

        $this->assertStringContainsString('<p>Olá <strong>mundo</strong>!</p>', $clean);
        $this->assertStringContainsString('<blockquote>Citação</blockquote>', $clean);
        $this->assertStringContainsString('<ul><li>Item</li></ul>', $clean);
        $this->assertStringContainsString('href="https://cacaloo.com.br"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_strips_script_tags_and_inline_event_handlers(): void
    {
        $html = '<p onclick="alert(1)">Texto</p><script>alert("xss")</script><img src="https://cacaloo.com.br/a.png" onerror="alert(1)"><iframe src="https://evil.com"></iframe>';

        $clean = $this->sanitizer->sanitize($html);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('alert(', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringContainsString('<p>Texto</p>', $clean);
        $this->assertStringContainsString('<img src="https://cacaloo.com.br/a.png">', $clean);
    }

    public function test_strips_dangerous_url_schemes_and_inline_styles(): void
    {
        $html = '<a href="javascript:alert(1)" style="color:red">Clique</a><img src="data:text/html,<script>alert(1)</script>">';

        $clean = $this->sanitizer->sanitize($html);

        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('data:text/html', $clean);
        $this->assertStringContainsString('<a>Clique</a>', $clean);
    }
}
