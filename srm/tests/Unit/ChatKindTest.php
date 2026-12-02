<?php

namespace Tests\Unit;

use App\Services\ChatService;
use PHPUnit\Framework\TestCase;

class ChatKindTest extends TestCase
{
    public function test_kind_from_mime(): void
    {
        $this->assertSame('IMAGE', ChatService::kindOf('image/jpeg', null));
        $this->assertSame('FILE', ChatService::kindOf('image/svg+xml', null)); // SVG rasm sifatida ko'rsatilmaydi
        $this->assertSame('AUDIO', ChatService::kindOf('audio/ogg', null));
        $this->assertSame('VIDEO', ChatService::kindOf('video/mp4', null));
        $this->assertSame('VIDEO', ChatService::kindOf('video/webm', 'VIDEO'));
        $this->assertSame('AUDIO', ChatService::kindOf('video/webm', 'AUDIO')); // audio-only webm video/* deb aniqlanadi
        $this->assertSame('FILE', ChatService::kindOf('application/pdf', 'AUDIO')); // hint faqat media uchun
    }
}
