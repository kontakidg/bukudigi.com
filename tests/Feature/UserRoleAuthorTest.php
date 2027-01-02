<?php

namespace Tests\Feature;

use App\Filament\Resources\AuthorResource\Pages\ListAuthors;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Mail\AuthorInvitedMail;
use App\Models\Author;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class UserRoleAuthorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function setRole(User $user, string $role): void
    {
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['role' => $role])->call('save')->assertHasNoFormErrors();
    }

    public function test_changing_role_to_author_creates_one_pending_author(): void
    {
        $user = User::factory()->create(['name' => 'Penulis Google', 'role' => 'user', 'google_id' => 'g-1']);

        $this->setRole($user, 'author');
        $this->setRole($user, 'author');

        $author = Author::where('user_id', $user->id)->sole();
        $this->assertSame(['Penulis Google', 'pending'], [$author->display_name, $author->status]);
        $this->assertNotNull($author->invited_at);
        Mail::assertQueued(AuthorInvitedMail::class, 1);
        Mail::assertQueued(AuthorInvitedMail::class, fn ($mail) => $mail->hasTo($user->email));

        // Belum tanda tangan: admin tidak bisa memverifikasi, hanya mengirim ulang undangan
        Livewire::test(ListAuthors::class)->assertCanSeeTableRecords([$author])->assertSee('Penulis Google')
            ->assertTableActionHidden('verify', $author)->callTableAction('invite', $author);
        Mail::assertQueued(AuthorInvitedMail::class, 2);

        $author->signTerms('Nama Lengkap', '127.0.0.1', 'uji');
        $this->assertSame('verified', $author->fresh()->status);
        Livewire::test(ListAuthors::class)->assertSee('Nama Lengkap')->assertTableActionHidden('invite', $author);
    }

    public function test_existing_author_and_other_roles_are_left_alone(): void
    {
        $old = User::factory()->create(['role' => 'user']);
        Author::create(['user_id' => $old->id, 'display_name' => 'Nama Pena', 'status' => 'verified']);
        $buyer = User::factory()->create(['role' => 'user']);

        $this->setRole($old, 'author');
        $this->setRole($buyer, 'user');

        $this->assertSame('verified', Author::where('display_name', 'Nama Pena')->sole()->status);
        $this->assertSame(1, Author::count());
        Mail::assertNothingQueued();
    }

    public function test_creating_a_user_as_author_creates_the_author(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Baru', 'email' => 'baru@example.com', 'role' => 'author', 'password' => 'rahasia-uji'])
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame('pending', Author::where('display_name', 'Baru')->sole()->status);
    }
}
