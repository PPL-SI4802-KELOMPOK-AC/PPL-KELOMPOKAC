<?php

namespace Tests\Support;

use Laravel\Dusk\Browser;

class GuiDemoBrowser extends Browser
{
    public function visit($url)
    {
        return parent::visit($url)->hold('PAGE', 7000);
    }

    public function click($selector = null)
    {
        return parent::click($selector)->hold('STEP', 7000);
    }

    public function press($button)
    {
        return parent::press($button)->hold('STEP', 7000);
    }

    public function pressForNavigation($button)
    {
        return parent::press($button)->hold('PAGE', 7000);
    }

    public function pressForChange($button)
    {
        return parent::press($button)->hold('CHANGE', 8000);
    }

    public function clickForChange($selector)
    {
        return parent::click($selector)->hold('CHANGE', 8000);
    }

    public function select($field, $value = null)
    {
        $browser = func_num_args() === 1 ? parent::select($field) : parent::select($field, $value);

        return $browser->hold('STEP', 7000);
    }

    public function type($field, $value)
    {
        $typingPause = $this->duration('TYPING', 250);
        $browser = $typingPause > 0
            ? $this->typeSlowly($field, $value, $typingPause)
            : parent::type($field, $value);

        return $browser->hold('STEP', 7000);
    }

    public function holdResult(): void
    {
        $this->hold('RESULT', 20000);
    }

    private function hold(string $step, int $default): static
    {
        $duration = $this->duration($step, $default);

        return $this->pauseIf($duration > 0, $duration);
    }

    private function duration(string $step, int $default): int
    {
        if (getenv('PBI_GUI_DEMO') !== '1') {
            return 0;
        }

        $value = getenv('PBI_GUI_DEMO_'.$step.'_MS');

        return $value === false || $value === '' ? $default : max(0, (int) $value);
    }
}
