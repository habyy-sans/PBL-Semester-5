<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cabang::query()->firstOrCreate(
            ['cabang_id' => 1],
            ['nama_cabang' => 'Cabang 1', 'alamat' => 'Alamat']
        );
    }

    private function makeUser(array $overrides = []): Pengguna
    {
        return Pengguna::query()->create(array_merge([
            'nama_lengkap' => 'Andi Wijaya',
            'username' => 'andi.kasir1',
            'email' => 'andi.kasir1@kopsync.id',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.kasir.db'),
            'cabang_id' => 1,
            'status' => 'aktif',
        ], $overrides));
    }

    private function assertResponseIsNotCached(TestResponse $response): void
    {
        $cacheDirectives = array_map(
            static fn (string $directive): string => trim($directive),
            explode(',', strtolower($response->headers->get('Cache-Control', '')))
        );

        foreach (['private', 'no-store', 'max-age=0', 'must-revalidate'] as $directive) {
            $this->assertContains($directive, $cacheDirectives);
        }

        $response
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeader('Expires', '0');
    }

    public function test_login_page_is_visible_to_guests(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertSee('name="turbo-cache-control" content="no-cache"', false);
        $this->assertResponseIsNotCached($response);
    }

    public function test_user_can_login_with_username_and_is_redirected_to_role_home(): void
    {
        $this->makeUser();

        $response = $this->post(route('login.attempt'), [
            'identifier' => 'andi.kasir1',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('kasir.pos'));
        $this->assertAuthenticated();
    }

    public function test_user_can_login_with_email(): void
    {
        $this->makeUser();

        $this->post(route('login.attempt'), [
            'identifier' => 'andi.kasir1@kopsync.id',
            'password' => 'password123',
        ])->assertRedirect(route('kasir.pos'));
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->makeUser();

        $response = $this->from(route('login'))->post(route('login.attempt'), [
            'identifier' => 'andi.kasir1',
            'password' => 'salah',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('value="andi.kasir1"', false)
            ->assertDontSee('value="salah"', false);
    }

    public function test_authenticated_pages_are_not_cached(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get(route('kasir.pos'));

        $response->assertOk()
            ->assertSee('name="turbo-cache-control" content="no-cache"', false);
        $this->assertResponseIsNotCached($response);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->makeUser(['status' => 'nonaktif']);

        $response = $this->from(route('login'))->post(route('login.attempt'), [
            'identifier' => 'andi.kasir1',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_guest_cannot_access_protected_pages(): void
    {
        $this->get(route('kasir.pos'))->assertRedirect(route('login'));
    }

    public function test_role_middleware_blocks_wrong_role(): void
    {
        $this->makeUser();

        $this->actingAs(Pengguna::query()->first())
            ->get(route('admin.user'))
            ->assertForbidden();
    }

    public function test_logout_invalidates_session(): void
    {
        $this->makeUser();

        $response = $this->actingAs(Pengguna::query()->first())
            ->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertResponseIsNotCached($response);

        $this->assertGuest();
        $this->get(route('kasir.pos'))->assertRedirect(route('login'));
    }
}
