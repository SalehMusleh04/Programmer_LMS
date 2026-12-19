<?php

namespace App\Providers;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\Payments\StripeCheckoutGateway;
use App\Services\Payments\StripeCheckoutGatewayAdapter;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StripeCheckoutGateway::class, StripeCheckoutGatewayAdapter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short names stored in quizzable_type / reviewable_type instead of full class names.
        Relation::enforceMorphMap([
            'lesson'  => Lesson::class,
            'section' => Section::class,
            'course'  => Course::class,
            'user'    => User::class,
        ]);
    }
}
