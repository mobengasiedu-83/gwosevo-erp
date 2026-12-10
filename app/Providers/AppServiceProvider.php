<?php

namespace App\Providers;

use App\Domain\Administration\Modules;
use App\Domain\Administration\Settings;
use App\Listeners\LogEmailActivity;
use App\Models\CommercialQuote;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;
use App\Policies\CommercialQuotePolicy;
use App\Policies\LeadPolicy;
use App\Policies\OpportunityPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Settings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(MessageSending::class, [LogEmailActivity::class, 'sending']);
        Event::listen(MessageSent::class, [LogEmailActivity::class, 'sent']);
        Event::listen(NotificationFailed::class, [LogEmailActivity::class, 'failed']);

        // A stock installation inherits the framework's sender name. Outbound mail
        // should arrive from the workspace, never from "Laravel"; an explicit
        // MAIL_FROM_NAME is left untouched.
        if (in_array(strtolower(trim((string) config('mail.from.name'))), ['', 'laravel'], true)) {
            config(['mail.from.name' => config('erp.brand.name')]);
        }
        RateLimiter::for('crm-lead-capture', fn ($request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('facebook-lead-webhook', fn ($request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('google-ads-webhook', fn ($request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('whatsapp-lead-webhook', fn ($request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('linkedin-lead-webhook', fn ($request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('snapchat-lead-webhook', fn ($request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('identity-security', fn ($request) => Limit::perMinute(30)->by((string) ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('identity-mfa', fn ($request) => Limit::perMinute(6)->by(($request->user()?->id ?? $request->session()->get('identity.pending.user_id', 'guest')).'|'.$request->ip()));
        RateLimiter::for('pbx-events', fn ($request) => Limit::perMinute(120)->by((string) ($request->route('connection') ?? $request->ip())));
        Gate::before(fn (User $user) => $user->hasAnyRole(['Super Admin', 'Superadmin', 'Administrator']) ? $user->isActive() : null);
        Gate::define('administer-system', fn (User $user) => $user->isSuperAdmin());
        View::composer('*', function ($view) {
            $view->with('erpSettings', app(Settings::class));
            $view->with('erpModules', app(Modules::class));
        });
        Gate::policy(Lead::class, LeadPolicy::class);
        Gate::policy(Opportunity::class, OpportunityPolicy::class);
        Gate::policy(CommercialQuote::class, CommercialQuotePolicy::class);
    }
}
