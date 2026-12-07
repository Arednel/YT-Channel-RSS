<?php

namespace Tests\Unit\Localization;

use App\Models\YoutubeChannel;
use App\Support\Localization\ErrorMessage;
use Illuminate\Support\Arr;
use Tests\TestCase;

class ErrorLocalizationTest extends TestCase
{
    public function test_all_catalog_error_codes_resolve_to_non_empty_messages(): void
    {
        $catalog = require base_path('lang/en/errors.php');
        $catalogCodes = array_keys(Arr::dot($catalog));

        $this->assertNotEmpty($catalogCodes);

        foreach ($catalogCodes as $errorCode) {
            $displayed = ErrorMessage::display($errorCode);

            $this->assertIsString($displayed);
            $this->assertNotSame('', trim($displayed));
            $this->assertNotSame($errorCode, $displayed);
        }
    }

    public function test_unknown_legacy_and_namespace_keys_fall_back_verbatim(): void
    {
        $this->assertNull(ErrorMessage::display(null));
        $this->assertSame('', ErrorMessage::display(''));
        $this->assertSame('legacy raw error', ErrorMessage::display('legacy raw error'));
        $this->assertSame('youtube', ErrorMessage::display('youtube'));
        $this->assertSame('youtube.channel', ErrorMessage::display('youtube.channel'));
    }

    public function test_youtube_channel_display_last_error_translates_codes_and_preserves_legacy_text(): void
    {
        $codedChannel = new YoutubeChannel([
            'last_error' => 'youtube.video.batch_failed',
        ]);
        $this->assertSame(
            __('errors.youtube.video.batch_failed'),
            $codedChannel->displayLastError()
        );

        $legacyChannel = new YoutubeChannel([
            'last_error' => 'Old stored error message.',
        ]);
        $this->assertSame('Old stored error message.', $legacyChannel->displayLastError());
    }
}
