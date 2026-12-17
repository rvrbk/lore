<?php

namespace App\Support;

/** The brands a page can be exported as. Logos are in resources/images/pdf, fonts in resources/fonts. */
enum PdfStyle: string
{
    case VerbeekUg = 'verbeek-ug';
    case PromptATool = 'prompt-a-tool';
    case JobScout = 'job-scout';
    case CrowdedAirport = 'crowded-airport';
    case Lore = 'lore';
    case Flowline = 'flowline';

    public function label(): string
    {
        return match ($this) {
            self::VerbeekUg => 'verbeek.ug',
            self::PromptATool => 'Prompt a Tool',
            self::JobScout => 'Job Scout',
            self::CrowdedAirport => 'Crowded Airport',
            self::Lore => 'Lore',
            self::Flowline => 'Flowline',
        };
    }

    public function domain(): string
    {
        return match ($this) {
            self::VerbeekUg => 'verbeek.ug',
            self::PromptATool => 'prompt-a-tool.com',
            self::JobScout => 'job-scout.cv',
            self::CrowdedAirport => 'crowded-airport.com',
            self::Lore => 'lore.verbeek.ug',
            self::Flowline => 'flowline.verbeek.ug',
        };
    }

    /** The name written next to the logo, for logos that are only an icon. */
    public function wordmark(): ?string
    {
        return match ($this) {
            self::PromptATool, self::JobScout, self::Flowline => $this->label(),
            default => null,
        };
    }

    /**
     * @return array{band: string, ink: string, accent: string, link: string, tint: string}
     */
    public function colors(): array
    {
        return match ($this) {
            self::VerbeekUg => ['band' => '#18222d', 'ink' => '#18222d', 'accent' => '#ff7a1a', 'link' => '#c65400', 'tint' => '#e8edf2'],
            self::PromptATool => ['band' => '#ffffff', 'ink' => '#111827', 'accent' => '#f8b803', 'link' => '#92600a', 'tint' => '#f3f4f6'],
            self::JobScout => ['band' => '#ffffff', 'ink' => '#111a1e', 'accent' => '#0f766e', 'link' => '#0f766e', 'tint' => '#e0f2ef'],
            self::CrowdedAirport => ['band' => '#ffffff', 'ink' => '#1e1b4b', 'accent' => '#6366f1', 'link' => '#4f46e5', 'tint' => '#eef2ff'],
            self::Lore => ['band' => '#181233', 'ink' => '#181233', 'accent' => '#6d49d8', 'link' => '#5a38bd', 'tint' => '#ece9fb'],
            self::Flowline => ['band' => '#0b2a3d', 'ink' => '#0b2a3d', 'accent' => '#0e7490', 'link' => '#0e7490', 'tint' => '#e0f2f7'],
        };
    }

    /**
     * @return array{heading: string, body: string} folders under resources/fonts
     */
    public function fonts(): array
    {
        return match ($this) {
            self::VerbeekUg, self::PromptATool => ['heading' => 'ubuntu', 'body' => 'ubuntu'],
            self::JobScout => ['heading' => 'ubuntu', 'body' => 'noto-sans'],
            self::CrowdedAirport => ['heading' => 'plus-jakarta-sans', 'body' => 'plus-jakarta-sans'],
            self::Lore => ['heading' => 'ibm-plex-mono', 'body' => 'ibm-plex-mono'],
            self::Flowline => ['heading' => 'plus-jakarta-sans', 'body' => 'noto-sans'],
        };
    }

    /** Text colour on the band colour. */
    public function onBand(): string
    {
        return $this->colors()['band'] === '#ffffff' ? $this->colors()['ink'] : '#ffffff';
    }

    /** Text colour on the accent colour. */
    public function onAccent(): string
    {
        return in_array($this, [self::VerbeekUg, self::PromptATool], true) ? $this->colors()['ink'] : '#ffffff';
    }
}
