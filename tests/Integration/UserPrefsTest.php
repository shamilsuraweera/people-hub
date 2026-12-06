<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{DB, Nav};
use App\Services\UserPrefsService;
use Tests\DbTestCase;

final class UserPrefsTest extends DbTestCase
{
    public function testSaveStoresOnlyWhitelistedValuesAndEmptyClearsThem(): void
    {
        $u = $this->makeUser('p@x.test');
        $stored = UserPrefsService::save($u, ['theme' => 'dark', 'palette' => 'plum', 'font' => 'comic', 'text' => '"><script>', 'evil' => 'x', 'accent' => '']);
        $this->assertSame(['theme' => 'dark', 'palette' => 'plum'], $stored);
        $this->assertSame($stored, UserPrefsService::load($u));
        $this->assertSame('theme=dark&palette=plum', DB::value('SELECT ui_prefs FROM users WHERE id=?', [$u]));
        UserPrefsService::save($u, []);
        $this->assertSame([], UserPrefsService::load($u));
        $this->assertNull(DB::value('SELECT ui_prefs FROM users WHERE id=?', [$u]));
    }

    public function testPrefsBelongToTheirUserOnly(): void
    {
        $a = $this->makeUser('a@x.test');
        $b = $this->makeUser('b@x.test');
        UserPrefsService::save($a, ['theme' => 'dark']);
        $this->assertSame([], UserPrefsService::load($b));
    }

    public function testPinToggleOrderAndLimit(): void
    {
        $u = $this->makeUser('pin@x.test');
        $allowed = ['/a', '/b', '/c', '/d', '/e', '/f', '/g'];
        $this->assertSame(['pinned' => true], UserPrefsService::togglePin($u, '/b', $allowed));
        UserPrefsService::togglePin($u, '/a', $allowed);
        UserPrefsService::togglePin($u, '/c', $allowed);
        $this->assertSame(['/b', '/a', '/c'], UserPrefsService::pins($u), 'pin order is kept');
        $this->assertSame(['pinned' => false], UserPrefsService::togglePin($u, '/a', $allowed));
        $this->assertSame(['/b', '/c'], UserPrefsService::pins($u));
        foreach (['/a', '/d', '/e', '/f'] as $h) { UserPrefsService::togglePin($u, $h, $allowed); }
        $this->assertCount(UserPrefsService::MAX_PINS, UserPrefsService::pins($u));
        $this->assertArrayHasKey('error', UserPrefsService::togglePin($u, '/g', $allowed), 'limit reached');
    }

    public function testCannotPinAnythingOutsideTheUsersMenu(): void
    {
        $u = $this->makeUser('pin@x.test');
        $this->assertArrayHasKey('error', UserPrefsService::togglePin($u, '/users', ['/', '/attendance']));
        $this->assertArrayHasKey('error', UserPrefsService::togglePin($u, 'https://evil.test', ['/']));
        $this->assertSame([], UserPrefsService::pins($u));
    }

    public function testNavWithPinsMovesItemsToTheTopWithoutDuplicates(): void
    {
        $sections = Nav::visible(7, '/attendance', fn() => true);
        $before = count(Nav::hrefs($sections));
        $out = Nav::withPins($sections, ['/payroll', '/attendance']);
        $this->assertSame('Pinned', $out[0]['title']);
        $this->assertSame(['/payroll', '/attendance'], array_column($out[0]['items'], 'href'), 'pin order, not menu order');
        $this->assertCount($before, Nav::hrefs($out), 'each item appears once');
        $this->assertTrue($out[0]['items'][1]['active'], 'active flag survives the move');
    }

    public function testEmptySectionsDisappearAfterEverythingInThemIsPinned(): void
    {
        $sections = Nav::visible(7, '/', fn() => true);
        $overview = Nav::hrefs([$sections[0]]);
        $out = Nav::withPins($sections, $overview);
        $this->assertSame(['Pinned'], array_slice(array_column($out, 'title'), 0, 1));
        $this->assertNotContains('Overview', array_column($out, 'title'));
    }

    public function testEveryNavItemHasAGuideDescription(): void
    {
        foreach (Nav::visible(7, '/', fn() => true) as $s) {
            $this->assertNotSame('', $s['about'], $s['title']);
            foreach ($s['items'] as $i) { $this->assertNotSame('', $i['desc'], $i['label']); }
        }
    }
}
