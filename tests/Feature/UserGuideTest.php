<?php

namespace Tests\Feature;

use Tests\TestCase;

class UserGuideTest extends TestCase
{
    public function test_the_guide_is_a_public_page_rendered_from_the_markdown_file(): void
    {
        $this->get(route('guide'))
            ->assertOk()
            ->assertSee('Panduan Anggota — Kebun Komunal')
            // Contents links point at heading ids that exist on the page.
            ->assertSee('href="#2-mengisi-laporan-tugas"', false)
            ->assertSee('id="2-mengisi-laporan-tugas"', false)
            // Screenshots are served by the app, not by relative paths into docs/.
            ->assertSee('src="/panduan/gambar/04-report.png"', false)
            ->assertDontSee('images/user-guide/', false);
    }

    public function test_every_screenshot_in_the_guide_exists(): void
    {
        preg_match_all('#src="(/panduan/gambar/[^"]+)"#', $this->get(route('guide'))->getContent(), $matches);

        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $url) {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        }
    }

    public function test_only_the_guide_screenshots_can_be_downloaded(): void
    {
        $this->get('/panduan/gambar/tidak-ada.png')->assertNotFound();
        $this->get('/panduan/gambar/..%2F..%2F..%2F.env')->assertNotFound();
        $this->get('/panduan/gambar/user-guide-member.md')->assertNotFound();
    }

    public function test_the_login_page_links_to_the_guide(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee(route('guide'), false);
    }
}
