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
    public function test_only_the_nav_scrolls_and_sign_out_is_pinned(UserRole $role, string $routeName): void
    {
        $user = User::factory()->create(['role' => $role, 'department_code' => 'CS']);

        $html = $this->actingAs($user)->get(route($routeName))->assertOk()->getContent();

        preg_match('/<aside id="sidebarMenu"[^>]*class="([^"]*)"/', $html, $aside);
        $this->assertStringContainsString('flex-col', $aside[1]);
        $this->assertStringContainsString('h-screen', $aside[1]);
        $this->assertStringNotContainsString('overflow-y-auto', $aside[1]);

        $this->assertMatchesRegularExpression('/<nav class="[^"]*flex-1[^"]*min-h-0[^"]*overflow-y-auto/', $html);
        $this->assertMatchesRegularExpression('/<div class="shrink-0 border-t[^"]*"[^>]*>(?:(?!<\/aside>).)*Sign out/s', $html);
        $this->assertStringContainsString('max-height:760px', $html);
    }
}
