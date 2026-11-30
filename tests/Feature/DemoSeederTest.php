<?php

use App\Enums\AccountStatus;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('the demo parent and teacher share one class and centre', function () {
    $parent = User::where('email', 'parent@ppakuthm.com')->firstOrFail();
    $teacher = User::where('email', 'teacher@ppakuthm.com')->firstOrFail();

    $children = $parent->students()->active()->get();

    expect($children)->toHaveCount(3)
        ->and($children->pluck('class')->unique()->values()->all())->toBe([$teacher->class])
        ->and($children->pluck('centre_id')->unique())->toHaveCount(1);

    foreach ($children as $child) {
        expect($teacher->canManage($child))->toBeTrue();
    }

    $visibleIds = Student::query()->visibleTo($teacher)->pluck('id');

    foreach ($children as $child) {
        expect($visibleIds)->toContain($child->id);
    }
});

test('the pending parent has a child in the demo class', function () {
    $pending = User::where('email', 'pending@ppakuthm.com')->firstOrFail();
    $teacher = User::where('email', 'teacher@ppakuthm.com')->firstOrFail();

    expect($pending->status)->toBe(AccountStatus::Pending);

    $child = $pending->students()->active()->firstOrFail();

    expect($child->class)->toBe($teacher->class)
        ->and($teacher->canManage($child))->toBeTrue();
});

test('every seeded child has a class teacher in their centre', function () {
    foreach (Student::all() as $student) {
        $teachers = User::staffForStudent($student);

        expect($teachers->contains(
            fn (User $teacher) => $teacher->class === null || $teacher->class === $student->class,
        ))->toBeTrue("No class teacher for {$student->name} ({$student->class}).");
    }
});

test('the pending parent is blocked with a localized inactive message', function () {
    $this->from('/login')
        ->post('/login', [
            'email' => 'pending@ppakuthm.com',
            'password' => 'password123',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => __('auth.inactive')]);
});

test('the demo parent sees three children and one class teacher', function () {
    $parent = User::where('email', 'parent@ppakuthm.com')->firstOrFail();

    $this->actingAs($parent)
        ->get(route('parent.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Parent/Dashboard')
            ->has('children', 3));

    $this->actingAs($parent)
        ->get(route('parent.teachers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Parent/Teachers')
            ->has('teachers', 1)
            ->where('teachers.0.email', 'teacher@ppakuthm.com'));
});
