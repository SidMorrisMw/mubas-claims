<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SidebarLayoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: UserRole, 1: string}>
     */
    public static function roles(): array
    {
        return [
            'lecturer' => [UserRole::Lecturer, 'lecturer.dashboard'],
            'hod' => [UserRole::Hod, 'hod.approvals'],
            'dean' => [UserRole::Dean, 'dean.approvals'],
            'finance' => [UserRole::Finance, 'finance.approvals'],
            'admin' => [UserRole::Admin, 'admin.dashboard'],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_the_nav_scrolls_and_profile_card_and_sign_out_are_pinned(UserRole $role, string $routeName): void
    {
        $user = User::factory()->create(['role' => $role, 'department_code' => 'CS']);

        $html = $this->actingAs($user)->get(route($routeName))->assertOk()->getContent();

        preg_match('/<aside id="sidebarMenu"[^>]*class="([^"]*)"/', $html, $aside);
        $this->assertStringContainsString('flex-col', $aside[1]);
        $this->assertStringContainsString('h-screen', $aside[1]);
        $this->assertStringContainsString('h-dvh', $aside[1]);
        $this->assertStringNotContainsString('overflow-y-auto', $aside[1]);
        $this->assertStringNotContainsString('max-height', $html);

        $this->assertSame(1, preg_match('#<nav class="[^"]*flex-1[^"]*min-h-0[^"]*overflow-y-auto[^"]*">(.*?)</nav>#s', $html, $nav));
        $this->assertStringNotContainsString('my-auto', $html);

        $this->assertSame(1, preg_match('#</nav>\s*<div class="shrink-0 border-t[^"]*">(.*?)</aside>#s', $html, $bottom));
        $this->assertStringContainsString('href="'.route('profile.edit').'"', $bottom[1]);
        $this->assertStringContainsString($user->email, $bottom[1]);
        $this->assertStringContainsString('Sign out', $bottom[1]);
        $this->assertStringContainsString('safe-area-inset-bottom', $bottom[0]);
    }

    public function test_mobile_top_bar_uses_the_local_crest_in_a_white_badge(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);

        $html = $this->actingAs($user)->get(route('lecturer.dashboard'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<header class="md:hidden[^"]*">(.*?)</header>#s', $html, $header));
        $this->assertStringContainsString('bg-white rounded-full', $header[1]);
        $this->assertStringContainsString(asset('images/MUBAS new logo.png'), $header[1]);
        $this->assertStringContainsString('h-9 w-9', $header[1]);
        $this->assertStringNotContainsString('accommodation.mubas.ac.mw', $html);
    }

    public function test_no_view_references_a_remote_logo_url(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile()) {
                $this->assertDoesNotMatchRegularExpression(
                    '#<img[^>]+src="https?://#i',
                    file_get_contents($file->getPathname()),
                    $file->getPathname().' has a remote image'
                );
            }
        }
    }

    #[DataProvider('roles')]
    public function test_profile_link_is_the_last_nav_item_for_every_role(UserRole $role, string $routeName): void
    {
        $user = User::factory()->create(['role' => $role, 'department_code' => 'CS']);

        $html = $this->actingAs($user)->get(route($routeName))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<nav class="[^"]*overflow-y-auto[^"]*">(.*?)</nav>#s', $html, $nav));
        $this->assertSame(1, substr_count($nav[1], 'href="'.route('profile.edit').'"'));
        $this->assertStringContainsString('>person</span> Profile', $nav[1]);

        preg_match_all('#<a href="([^"]+)"#', $nav[1], $links);
        $this->assertSame(route('profile.edit'), end($links[1]));
        $this->assertStringNotContainsString('border-t', $nav[1]);
    }

    public function test_profile_link_is_highlighted_in_nav_only_on_the_profile_route(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);

        $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();

        preg_match('#<nav class="[^"]*overflow-y-auto[^"]*">(.*?)</nav>#s', $html, $nav);
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('profile.edit'), '#').'" class="[^"]*bg-white/10 rounded-md text-sm font-medium#', $nav[1]);

        preg_match('#</nav>\s*<div class="shrink-0 border-t[^"]*">(.*?)</aside>#s', $html, $bottom);
        $this->assertDoesNotMatchRegularExpression('#href="'.preg_quote(route('profile.edit'), '#').'" class="[^"]*\sbg-white/10(\s|")#', $bottom[1]);
        $this->assertStringContainsString('href="'.route('profile.edit').'"', $bottom[1]);
    }

    public function test_sidebar_avatar_initials_skip_the_title(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS', 'name' => 'Mr Giovannie Makondi']);

        $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#</nav>\s*<div class="shrink-0 border-t[^"]*">(.*?)</aside>#s', $html, $bottom));
        $this->assertMatchesRegularExpression('#rounded-full[^>]*>GM</span>#', $bottom[1]);
        $this->assertStringNotContainsString('>MG</span>', $html);
    }
}
