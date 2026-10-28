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
        $this->assertStringNotContainsString('overflow-y-auto', $aside[1]);
        $this->assertStringNotContainsString('max-height', $html);

        $this->assertSame(1, preg_match('#<nav class="[^"]*flex-1[^"]*min-h-0[^"]*overflow-y-auto[^"]*">(.*?)</nav>#s', $html, $nav));
        $this->assertStringNotContainsString(route('profile.edit'), $nav[1]);
        $this->assertStringNotContainsString('>person</span>', $nav[1]);
        $this->assertStringNotContainsString('my-auto', $html);

        $this->assertSame(1, preg_match('#</nav>\s*<div class="shrink-0 border-t[^"]*">(.*?)</aside>#s', $html, $bottom));
        $this->assertStringContainsString('href="'.route('profile.edit').'"', $bottom[1]);
        $this->assertStringContainsString($user->email, $bottom[1]);
        $this->assertStringContainsString('Sign out', $bottom[1]);
    }
}
