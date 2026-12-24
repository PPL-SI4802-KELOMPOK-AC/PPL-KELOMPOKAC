<?php

namespace Tests\Unit;

use App\Services\DuskReviewDatabase;
use PHPUnit\Framework\TestCase;

final class DuskReviewScopeTest extends TestCase
{
    public function test_only_pbi15_and_pbi18_ticket_and_email_are_recognized(): void
    {
        self::assertSame('TC1501-ABCDEFGHIJ', DuskReviewDatabase::runFromTicket('PLTS-DUSK-TC1501-ABCDEFGHIJ-1'));
        self::assertSame('TC1812-ABCDEFGHIJ', DuskReviewDatabase::runFromEmail('dusk-tc1812-abcdefghij-12345678@tim-uji.example.test'));
        self::assertSame('TC1813-ABCDEFGHIJ', DuskReviewDatabase::runFromEmail('dusk-tc1813-abcdefghij-12345678@tim-uji.example.test'));
        self::assertNull(DuskReviewDatabase::runFromEmail('dusk-tc1814-abcdefghij-12345678@tim-uji.example.test'));
        self::assertNull(DuskReviewDatabase::runFromEmail('dusk-tc1513-abcdefghij-12345678@tim-uji.example.test'));
        self::assertNull(DuskReviewDatabase::runFromTicket('PLTS-UJI-TIM-LAYAK'));
        self::assertNull(DuskReviewDatabase::runFromTicket('PLTS-DUSK-TC1901-ABCDEFGHIJ-1'));
        self::assertNull(DuskReviewDatabase::runFromEmail('admin@tim-uji.example.test'));
        self::assertNull(DuskReviewDatabase::runFromEmail('dusk-tc1501-abcdefghij-12345678@example.com'));
    }

    public function test_password_update_supports_schema_with_or_without_remember_token(): void
    {
        self::assertSame(['password' => 'hash'], DuskReviewDatabase::passwordColumns((object) ['id' => 1], 'hash'));
        self::assertSame(['password' => 'hash', 'remember_token' => null],
            DuskReviewDatabase::passwordColumns((object) ['id' => 1, 'remember_token' => 'old'], 'hash'));
    }

    public function test_fixture_must_be_active_and_match_the_requested_run(): void
    {
        $user = (object) [
            'name' => 'Petugas Dusk TC1501-ABCDEFGHIJ',
            'email' => 'dusk-tc1501-abcdefghij-12345678@tim-uji.example.test',
            'role' => 'pemerintah',
            'is_active' => 1,
        ];
        self::assertTrue(DuskReviewDatabase::isFixture($user, 'TC1501-ABCDEFGHIJ'));
        self::assertFalse(DuskReviewDatabase::isFixture($user, 'TC1502-ABCDEFGHIJ'));
        $user->role = 'admin';
        self::assertFalse(DuskReviewDatabase::isFixture($user));
        $user->role = 'pemerintah';
        $user->is_active = 0;
        self::assertFalse(DuskReviewDatabase::isFixture($user));
        $user->is_active = 1;
        $user->deletion_eligible = 1;
        self::assertFalse(DuskReviewDatabase::isFixture($user));
        $user->deletion_eligible = 0;
        $user->name = 'Akun bukan fixture';
        self::assertFalse(DuskReviewDatabase::isFixture($user));
    }
}
