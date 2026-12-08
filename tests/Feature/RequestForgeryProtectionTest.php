<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RequestForgeryProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_token_checks_reject_mutations_without_csrf_and_allow_valid_logout(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $program = StudyProgram::factory()->create();
        $faculty = User::factory()->create(['role' => UserRole::FACULTY_ADMIN, 'faculty_id' => $program->faculty_id, 'is_active' => true]);
        $curriculum = Curriculum::factory()->create(['study_program_id' => $program->id]);
        $this->post(route('login.store'), ['email' => $faculty->email, 'password' => 'password'])->assertStatus(419);
        $this->actingAs($faculty)->post(route('faculty-admin.monitoring.reminders.store', $program), ['reminder_type' => 'curriculum_missing'])->assertStatus(419);
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertStatus(419);
        $this->post(route('internal.monev-reports.revoke', [$program, 1, 1]), ['reason' => 'forged'])->assertStatus(419);
        $this->post(route('internal.monev-reports.reconcile-reminder', [$program, 1, 1]), ['confirm_reconciliation' => '1'])->assertStatus(419);
        $this->put(route('admin.curricula.update', $curriculum), ['name' => 'forged'])->assertStatus(419);
        $this->delete(route('admin.courses.destroy', 999))->assertStatus(419);
        $this->post(route('logout'))->assertStatus(419);
        $this->assertAuthenticatedAs($faculty);
        $this->withSession(['_token' => 'known-test-token'])->post(route('logout'), ['_token' => 'known-test-token'])->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_mutation_routes_keep_web_middleware_and_no_get_alias(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) && ! str_starts_with($route->uri(), 'storage/')) {
                $this->assertContains('web', $route->gatherMiddleware(), $route->uri());
                $this->assertNotContains('GET', $route->methods(), $route->uri());
            }
        }
        $this->get('/logout')->assertStatus(405);
    }
}
