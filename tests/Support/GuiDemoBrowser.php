<?php

namespace Tests\Support;

use Laravel\Dusk\Browser;

class GuiDemoBrowser extends Browser
{
    private const DEFAULT_PAUSES = [
        'STEP' => 1200,
        'PAGE' => 1600,
        'CHANGE' => 2000,
        'TYPING' => 120,
        'RESULT' => 4000,
    ];

    public function visit($url)
    {
        parent::visit($url);

        // Dusk authentication helpers visit internal endpoints before the visible page.
        if (is_string($url) && str_starts_with(ltrim(parse_url($url, PHP_URL_PATH) ?? '', '/'), '_dusk/')) {
            return $this;
        }

        return $this->holdPage();
    }

    public function refresh()
    {
        return parent::refresh()->holdPage();
    }

    public function back()
    {
        return parent::back()->holdPage();
    }

    public function forward()
    {
        return parent::forward()->holdPage();
    }

    public function resize($width, $height)
    {
        return parent::resize($width, $height)->hold('STEP');
    }

    public function mouseover($selector)
    {
        return parent::mouseover($selector)->hold('STEP');
    }

    public function click($selector = null)
    {
        return parent::click($selector)->hold('STEP');
    }

    public function press($button)
    {
        return parent::press($button)->hold('STEP');
    }

    public function pressForNavigation($button)
    {
        return parent::press($button)->holdPage();
    }

    public function pressForChange($button)
    {
        return parent::press($button)->hold('CHANGE');
    }

    public function clickForChange($selector)
    {
        return parent::click($selector)->hold('CHANGE');
    }

    public function select($field, $value = null)
    {
        $browser = func_num_args() === 1 ? parent::select($field) : parent::select($field, $value);

        return $browser->hold('STEP');
    }

    public function type($field, $value)
    {
        $typingPause = $this->duration('TYPING');
        $browser = $typingPause > 0
            ? $this->typeSlowly($field, $value, $typingPause)
            : parent::type($field, $value);

        return $browser->hold('STEP');
    }

    public function holdResult(): void
    {
        $this->hold('RESULT');
    }

    private function holdPage(): static
    {
        if ($this->demoEnabled()) {
            $this->waitUntil('document.readyState !== "loading"', 10);
        }

        return $this->hold('PAGE');
    }

    private function hold(string $step): static
    {
        $duration = $this->duration($step);

        return $this->pauseIf($duration > 0, $duration);
    }

    private function duration(string $step): int
    {
        if (! $this->demoEnabled()) {
            return 0;
        }

        $value = getenv('PBI_GUI_DEMO_'.$step.'_MS');

        return $value === false || $value === '' ? self::DEFAULT_PAUSES[$step] : max(0, (int) $value);
    }

    private function demoEnabled(): bool
    {
        return in_array(getenv('PBI_GUI_DEMO'), [false, '', '1'], true);
    }
}
