<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The member user guide as a public web page. The single source is docs/user-guide-member.md
 * (and its screenshots), so the page and the file in git never drift apart. It holds no secrets,
 * so it needs no login: members can open it from the login page or from a link.
 */
class UserGuideController extends Controller
{
    private const MARKDOWN = 'docs/user-guide-member.md';

    private const IMAGES = 'docs/images/user-guide';

    public function show()
    {
        $markdown = file_get_contents(base_path(self::MARKDOWN));

        // Screenshots live in docs/ for GitHub readers; on the web they are served by image().
        $markdown = str_replace('](images/user-guide/', '](/panduan/gambar/', $markdown);

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'insert' => 'none',
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
            ],
        ], [new HeadingPermalinkExtension]);

        return view('guide', ['html' => $html]);
    }

    public function image(string $file): BinaryFileResponse
    {
        // Only the screenshots of the guide: a plain file name, nothing that climbs out of the folder.
        abort_unless(preg_match('/^[A-Za-z0-9._-]+\.png$/', $file) === 1 && ! str_contains($file, '..'), 404);

        $path = base_path(self::IMAGES.'/'.$file);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }
}
