<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class QuizTestSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Quiz fixtures are only for development and testing.');
        }

        DB::transaction(function () {
            $teacher = $this->account('instructor', 'instructor');
            $category = Category::firstOrCreate(['slug' => 'quiz-lab'], ['name' => 'Programming Lab']);
            $course = $teacher->courses()->firstOrCreate(['title' => 'Python Basics - Quiz Lab'], [
                'category_id' => $category->id,
                'description' => 'Trace Python expressions, branch on conditions and write functions that process lists.',
                'price' => 0, 'level' => 'beginner', 'status' => 'published',
            ]);

            $topics = [
                'Values and decisions' => [
                    'Numbers and expressions' => 'In Python, assignment binds a name to a value. For n = 17, n // 5 gives the integer quotient 3, n % 5 gives the remainder 2, and n / 5 gives 3.4. Multiplication precedes addition: 2 + 3 * 4 evaluates to 14, while (2 + 3) * 4 evaluates to 20.',
                    'Branching at boundaries' => 'An if/elif/else chain executes the first matching branch. For a passing mark of 60, use if score >= 60: print("pass") and otherwise print("retry"). Check scores 59, 60 and 61. Using > instead of >= incorrectly rejects the boundary value. Use == for comparison, not assignment.',
                ],
                'Iteration and functions' => [
                    'Loops and lists' => 'range(1, 5) includes 1 through 4 and excludes 5. Initialize total = 0 before a loop and use total += n inside the loop to get 10. To sum only even values, add a guard n % 2 == 0. For an empty list the loop body never runs, so the sum remains zero.',
                    'Defining a function' => 'def square(x): return x * x defines a function that returns the product. Calling square(-3) gives 9. A print statement displays a value but does not return it to the caller. A function without an explicit return produces None. Test the function with zero, negative and positive integers.',
                ],
            ];

            foreach (array_keys($topics) as $index => $name) {
                $section = $course->sections()->firstOrCreate(['title' => $name], ['order' => $index + 1]);
                $order = 1;
                foreach ($topics[$name] as $title => $content) {
                    $section->lessons()->firstOrCreate(['title' => $title], [
                        'type' => 'reading', 'content' => $content, 'duration' => 10, 'order' => $order++,
                    ]);
                }
            }

            foreach (['student1', 'student2'] as $name) {
                $course->enrollments()->firstOrCreate(['user_id' => $this->account($name, 'student')->id]);
            }
        });
    }

    private function account(string $name, string $role): User
    {
        $user = User::firstOrNew(['email' => "quiz.$name@example.test"]);
        if (! $user->exists) {
            $user->forceFill([
                'name' => 'Quiz Lab '.ucfirst($name),
                'role' => $role,
                'status' => 'active',
                'password' => env('QUIZ_TEST_PASSWORD') ?: Str::random(32),
            ])->save();
        }

        if ($user->role !== $role || $user->status !== 'active' || $user->name !== 'Quiz Lab '.ucfirst($name)) {
            throw new LogicException('Quiz fixture account conflicts with an existing user.');
        }

        return $user;
    }
}
