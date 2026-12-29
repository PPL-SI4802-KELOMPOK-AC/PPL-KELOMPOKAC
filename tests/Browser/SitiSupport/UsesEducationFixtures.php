<?php

namespace Tests\Browser\SitiSupport;

use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\Support\IsolatesDuskEnvironment;

trait UsesEducationFixtures
{
    use IsolatesDuskEnvironment;
    use UsesTeamFixtures;

    private static array $originalEnvironment = [];

    private function educationEnvironment(int $port): array
    {
        $environment = TeamDatabase::environment($this->runtime, $port);
        $this->beginRun($this->runtime);
        $environment['SITI_FIXTURE_JOURNAL'] = $this->journal;
        self::applyEnvironment($environment);

        return $environment;
    }

    protected function label(string $text): string
    {
        return $text.' '.$this->runId;
    }

    protected function pages(Browser $browser): \Generator
    {
        $next = '.pagination a[rel="next"], .admin-pagination a[rel="next"]';
        $visited = [];
        yield $browser;
        while ($browser->element($next)) {
            $url = $browser->attribute($next, 'href');
            $this->assertArrayNotHasKey($url, $visited, 'Pagination berulang.');
            $visited[$url] = true;
            $browser->click($next)->waitUntil('window.location.href === '.json_encode($url));
            yield $browser;
        }
    }

    protected function findOnPages(Browser $browser, string $selector): void
    {
        foreach ($this->pages($browser) as $page) {
            if ($page->element($selector)) {
                break;
            }
        }
        $browser->waitFor($selector);
    }

    protected function findPublished(Browser $browser, string $title): void
    {
        $path = route('edukasi.show', \Illuminate\Support\Str::slug($this->label($title)), absolute: false);
        $this->findOnPages($browser, 'a[href$="'.$path.'"]');
    }

    private function signInFixture(Browser $browser, User $user, string $destination): void
    {
        $browser->waitFor('#email')
            ->type('email', $user->email)
            ->type('password', $this->fixturePasswords[$user->email])
            ->pause(self::STEP_DELAY);
        $this->press($browser, 'Masuk')
            ->waitForLocation(route($destination, absolute: false))
            ->pause(self::STEP_DELAY);
    }
}
