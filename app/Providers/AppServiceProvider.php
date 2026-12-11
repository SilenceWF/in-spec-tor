<?php

namespace App\Providers;

use App\Mail\GraphTransport;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Policies\SubmissionPolicy;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Short, stable names in polymorphic columns (audit subjects).
        Relation::enforceMorphMap([
            'user' => User::class,
            'department' => Department::class,
            'attachment' => Attachment::class,
            'form' => Form::class,
            'submission' => Submission::class,
        ]);

        Gate::policy(Submission::class, SubmissionPolicy::class);

        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);

        Mail::extend('graph', fn () => new GraphTransport(
            (string) config('services.microsoft.tenant'),
            (string) config('services.microsoft.client_id'),
            (string) config('services.microsoft.client_secret'),
        ));
    }
}
