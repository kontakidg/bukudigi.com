<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookProject;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Working files of a book project. Registered inside the admin panel, so only admins get here. */
class BookProjectFileController extends Controller
{
    public function __invoke(BookProject $project, string $file): BinaryFileResponse
    {
        $headers = ['Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff'];

        if (in_array($file, ['pdf', 'epub'], true)) {
            $path = $project->filePath($file) ?? abort(404);
            $name = (Str::slug($project->displayTitle()) ?: 'book').'.'.$file;

            return request()->boolean('view') && $file === 'pdf'
                ? response()->file($path, $headers)
                : response()->download($path, $name, $headers);
        }

        // Tanpa akhiran .jpg di URL: nginx aaPanel menganggap *.jpg file statis (404)
        abort_unless(preg_match('/^(?:thumb|cover|art-\d{1,3})$/', $file), 404);
        $path = $project->path("{$file}.jpg");
        abort_unless(is_file($path), 404);

        return response()->file($path, $headers);
    }
}
