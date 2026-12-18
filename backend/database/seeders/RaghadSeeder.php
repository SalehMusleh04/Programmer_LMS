<?php

namespace Database\Seeders;

use App\Models\{Category, Course, Enrollment, Lesson, LessonProgress, Option, Question, Quiz, Section, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RaghadSeeder extends Seeder
{
    public function run(): void
    {
        $instructor = User::firstOrCreate(['email' => 'raghad.instructor@example.com'], [
            'name' => 'Alex Morgan', 'password' => Hash::make('password123'),
        ]);
        if ($instructor->wasRecentlyCreated) {
            $instructor->forceFill(['role' => 'instructor', 'status' => 'active'])->save();
        }
        $student = User::firstOrCreate(['email' => 'raghad.student@example.com'], [
            'name' => 'Demo Student', 'password' => Hash::make('password123'),
        ]);
        $category = Category::firstOrCreate(['slug' => 'raghad-web-development'], ['name' => 'Web Development']);
        $course = Course::firstOrCreate(['instructor_id' => $instructor->id, 'title' => 'Web Development Fundamentals'], [
            'category_id' => $category->id,
            'description' => 'Build a strong foundation in web development with practical lessons on HTML, CSS and JavaScript.',
            'price' => 0, 'level' => 'beginner', 'status' => 'published',
        ]);
        $enrollment = Enrollment::firstOrCreate(['user_id' => $student->id, 'course_id' => $course->id]);
        $topics = [
            ['Getting Started', 'Welcome to Web Development', 'Learn how websites work and prepare your development environment.', 'What does HTML stand for?', 'HyperText Markup Language', 'Home Tool Markup Language'],
            ['HTML Essentials', 'Your First Web Page', 'Discover how HTML elements give structure to a web page.', 'Which element creates a paragraph?', '<p>', '<div>'],
            ['CSS and JavaScript', 'Style and Interactivity', 'Use CSS to style your page and JavaScript to make it interactive.', 'Which language styles a web page?', 'CSS', 'SQL'],
        ];
        $firstLesson = null;
        foreach ($topics as $index => [$sectionTitle, $lessonTitle, $content, $questionText, $correct, $incorrect]) {
            $section = Section::firstOrCreate(['course_id' => $course->id, 'title' => $sectionTitle], ['order' => $index + 1]);
            $lesson = Lesson::firstOrCreate(['section_id' => $section->id, 'title' => $lessonTitle], ['type' => 'reading', 'content' => $content, 'duration' => 10 + $index * 5, 'order' => 1]);
            $firstLesson ??= $lesson;
            $quiz = Quiz::firstOrCreate(['quizzable_type' => $section->getMorphClass(), 'quizzable_id' => $section->id, 'title' => 'Quiz '.($index + 1)], ['pass_score' => 60]);
            $question = Question::firstOrCreate(['quiz_id' => $quiz->id, 'question_text' => $questionText], ['type' => 'mcq']);
            Option::firstOrCreate(['question_id' => $question->id, 'option_text' => $correct], ['is_correct' => true]);
            Option::firstOrCreate(['question_id' => $question->id, 'option_text' => $incorrect], ['is_correct' => false]);
        }
        $final = Quiz::firstOrCreate(['quizzable_type' => $course->getMorphClass(), 'quizzable_id' => $course->id, 'title' => 'Final Exam'], ['pass_score' => 60]);
        foreach ($topics as [, , , $questionText, $correct, $incorrect]) {
            $question = Question::firstOrCreate(['quiz_id' => $final->id, 'question_text' => $questionText], ['type' => 'mcq']);
            Option::firstOrCreate(['question_id' => $question->id, 'option_text' => $correct], ['is_correct' => true]);
            Option::firstOrCreate(['question_id' => $question->id, 'option_text' => $incorrect], ['is_correct' => false]);
        }
        if ($enrollment->wasRecentlyCreated) {
            LessonProgress::firstOrCreate(['user_id' => $student->id, 'lesson_id' => $firstLesson->id], ['is_completed' => true, 'completed_at' => now()]);
            $enrollment->update(['progress_percent' => 33]);
        }
    }
}
