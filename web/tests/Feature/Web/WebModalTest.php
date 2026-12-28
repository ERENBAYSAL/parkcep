<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class WebModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_modal_has_a_close_button(): void
    {
        // Tum pencereler ayni bilesenden gelir: kapatma dugmesi (x), Esc ve disari tiklama.
        $html = Blade::render('<x-modal show="open" title="Deneme">icerik</x-modal>');

        $this->assertStringContainsString('aria-label="Kapat"', $html);
        $this->assertStringContainsString('open = false', $html);
        $this->assertStringContainsString('@keydown.escape.window', $html);

        $custom = Blade::render('<x-modal show="open" title="Deneme" close="closeIt()">icerik</x-modal>');

        $this->assertStringContainsString('closeIt()', $custom);
        $this->assertStringNotContainsString('open = false', $custom);
    }
}
