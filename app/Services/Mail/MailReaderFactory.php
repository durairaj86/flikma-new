<?php

namespace App\Services\Mail;

/** Picks the right reader for the provider saved in Settings › Auto Mail Detect. */
class MailReaderFactory
{
    public function for(array $settings): MailReader
    {
        $provider = MailSettings::provider($settings);

        return $provider === 'outlook'
            ? app(OutlookMailReader::class)
            : app(ImapMailReader::class);
    }
}
