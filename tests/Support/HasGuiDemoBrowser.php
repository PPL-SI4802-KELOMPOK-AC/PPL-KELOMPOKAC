<?php

namespace Tests\Support;

trait HasGuiDemoBrowser
{
    protected function newBrowser($driver): GuiDemoBrowser
    {
        return new GuiDemoBrowser($driver);
    }

    protected function holdGuiDemoResult(): void
    {
        // Dusk keeps the primary window open until class teardown.
        (static::$browsers[0] ?? null)?->holdResult();
    }
}
