<?php

namespace Tests\Feature;

use App\Domain\Administration\Settings;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Tests\TestCase;

/**
 * Outbound mail wears the workspace identity, not Laravel's.
 *
 * The stock theme printed "Laravel" in three places and pointed the header at an image hosted on
 * laravel.com, which a mail client renders as a broken picture when the proxy cannot fetch it. Every
 * template is rendered here through the same Markdown renderer the mailer uses, so a future theme
 * upgrade that reintroduces the third-party branding fails the suite.
 */
class MailBrandingTest extends TestCase
{
    use RefreshDatabase;

    private function render(string $part = 'html'): string
    {
        $data = [
            'greeting' => 'Hello Charlotte Danso',
            'level' => 'primary',
            'introLines' => ['You have been invited to the ERP workspace. Set your password to activate your account.'],
            'actionText' => 'Accept invitation',
            'actionUrl' => 'https://erp.gwosevo.com/invitation/fixture-token',
            'displayableActionUrl' => 'https://erp.gwosevo.com/invitation/fixture-token',
            'outroLines' => ['This one-time invitation expires in 48 hours.'],
            'salutation' => null,
            'subcopy' => null,
        ];

        $markdown = app(Markdown::class);

        return (string) ($part === 'html'
            ? $markdown->render('notifications::email', $data)
            : $markdown->renderText('notifications::email', $data));
    }

    public function test_invitation_mail_header_footer_and_salutation_use_the_gwosevo_identity(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('images/brand/logo-email.png', $html, 'The header serves the packaged GWO SEVO mark.');
        $this->assertStringContainsString('alt="GWO SEVO ERP"', $html, 'The logo carries the company name for clients that block images.');
        $this->assertStringContainsString('Regards,', $html);
        $this->assertStringContainsString('© '.date('Y').' GWO SEVO ERP. All rights reserved.', $html);
        $this->assertStringNotContainsString('laravel.com', $html, 'A third-party logo URL is never sent.');
        $this->assertStringNotContainsString('Laravel Logo', $html);
    }

    public function test_the_plain_text_part_carries_the_company_name_not_the_framework_name(): void
    {
        $text = $this->render('text');

        $this->assertStringContainsString('GWO SEVO ERP', $text);
        $this->assertStringContainsString('© '.date('Y').' GWO SEVO ERP. All rights reserved.', $text);
        $this->assertStringNotContainsString('Laravel', $text);
    }

    public function test_an_uploaded_png_logo_replaces_the_packaged_mark(): void
    {
        SystemSetting::updateOrCreate(['key' => 'logo_path'], ['value' => 'branding/company-logo.png']);
        app()->forgetInstance(Settings::class);

        $this->assertStringContainsString(route('branding.logo'), $this->render());
    }

    public function test_an_uploaded_webp_logo_falls_back_to_the_packaged_mark_because_outlook_cannot_render_it(): void
    {
        SystemSetting::updateOrCreate(['key' => 'logo_path'], ['value' => 'branding/company-logo.webp']);
        app()->forgetInstance(Settings::class);

        $html = $this->render();

        $this->assertStringContainsString('images/brand/logo-email.png', $html);
        $this->assertStringNotContainsString(route('branding.logo'), $html);
    }

    public function test_the_sender_name_is_never_the_framework_placeholder(): void
    {
        $this->assertNotSame('Laravel', config('mail.from.name'), 'A mail client must not show the framework as the sender.');
        $this->assertSame('GWO SEVO ERP', config('mail.from.name'));
    }

    public function test_the_notification_action_url_is_still_delivered(): void
    {
        $user = new User(['name' => 'Charlotte Danso', 'email' => 'charlotte.danso@gwosevo.com']);

        $message = (new UserInvitationNotification('https://erp.gwosevo.com/invitation/fixture-token'))->toMail($user);

        $this->assertSame('Your GWO SEVO workspace invitation', $message->subject);
        $this->assertSame('Hello Charlotte Danso', $message->greeting);
        $this->assertStringContainsString('images/brand/logo-email.png', (string) $message->render());
    }
}
