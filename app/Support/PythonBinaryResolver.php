<?php

namespace App\Support;

use App\Exceptions\YoutubeException;
use Illuminate\Support\Facades\File;

class PythonBinaryResolver
{
    public static function resolveVenv(): ?string
    {
        $venvCandidates = [
            base_path('python/venv/Scripts/python.exe'),
            base_path('python/venv/bin/python'),
        ];

        foreach ($venvCandidates as $candidate) {
            if (File::exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public static function resolveVenvOrFail(): string
    {
        $venvPython = self::resolveVenv();
        if ($venvPython === null) {
            throw new YoutubeException('youtube.yt_dlp.venv_missing');
        }

        return $venvPython;
    }

    public static function resolve(): string
    {
        return self::resolveVenv() ?? 'python';
    }
}
