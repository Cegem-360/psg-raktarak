<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ContactForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class ContactFormMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notification_is_sent_from_a_separate_website_address(): void
    {
        // Gmail files mail "from yourself" under Sent, so the admin copy must not come from the admin address.
        Log::spy();

        Livewire::test(ContactForm::class)
            ->set('name', 'Teszt Elek')
            ->set('email', 'teszt.elek@example.com')
            ->set('phone', '+36 30 123 4567')
            ->set('contact_subject', 'Teszt ingatlan')
            ->set('message', 'Érdekelne az iroda.')
            ->set('privacy', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('sent', true)
            ->assertSet('message', '')
            ->assertDispatched('notify', type: 'success');

        $emails = resolve(Mailer::class)->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage());
        $adminEmail = $emails->first(fn (Email $email): bool => $email->getTo()[0]->getAddress() === config('mail.admin_address'));

        $this->assertCount(3, $emails);
        $this->assertNotNull($adminEmail);
        $this->assertSame('weboldal@psg-raktarak.hu', $adminEmail->getFrom()[0]->getAddress());
        $this->assertSame('teszt.elek@example.com', $adminEmail->getReplyTo()[0]->getAddress());
        Log::shouldHaveReceived('info')->with('Contact form emails sent', Mockery::type('array'))->once();
    }

    public function test_invalid_submission_shows_errors_and_sends_nothing(): void
    {
        Livewire::test(ContactForm::class)
            ->set('email', 'nem-email')
            ->call('submit')
            ->assertHasErrors(['name' => 'required', 'email' => 'email', 'privacy' => 'accepted'])
            ->assertSee('A név megadása kötelező.')
            ->assertSeeHtml('border-red-500')
            ->assertSet('sent', false);

        $this->assertCount(0, resolve(Mailer::class)->getSymfonyTransport()->messages());
    }

    public function test_confirmation_to_the_visitor_does_not_repeat_their_message(): void
    {
        // Spam bots type a victim's address and a phishing text; the confirmation must not deliver that text.
        $this->validContactForm()
            ->set('message', 'Érdekelne az iroda.')
            ->call('submit')
            ->assertHasNoErrors();

        $confirmation = resolve(Mailer::class)->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage())
            ->first(fn (Email $email): bool => $email->getTo()[0]->getAddress() === 'teszt.elek@example.com');

        $this->assertNotNull($confirmation);
        $this->assertStringNotContainsString('Érdekelne az iroda.', (string) $confirmation->getHtmlBody());
    }

    public function test_message_with_a_link_is_rejected_and_nothing_is_sent(): void
    {
        $this->validContactForm()
            ->set('message', '-> https://share.google/WeHU6xYg6aOqPmBh7 << You secured a gift')
            ->call('submit')
            ->assertHasErrors(['message'])
            ->assertSee('Kérjük, ne írjon linket')
            ->assertSet('sent', false);

        $this->assertCount(0, resolve(Mailer::class)->getSymfonyTransport()->messages());
    }

    public function test_filled_honeypot_is_dropped_silently(): void
    {
        $this->validContactForm()
            ->set('extraFields.my_name', 'http://spam.example')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertNotDispatched('notify')
            ->assertSet('sent', false);

        $this->assertCount(0, resolve(Mailer::class)->getSymfonyTransport()->messages());
    }

    public function test_message_sent_faster_than_a_person_could_type_it_is_dropped_silently(): void
    {
        config(['honeypot.amount_of_seconds' => 3]);
        $form = $this->validContactForm();

        $form->call('submit')
            ->assertNotDispatched('notify')
            ->assertSet('sent', false);

        $this->assertCount(0, resolve(Mailer::class)->getSymfonyTransport()->messages());

        $this->travel(4)->seconds();

        $form->call('submit')->assertDispatched('notify', type: 'success');
    }

    public function test_fourth_message_within_an_hour_from_one_address_is_refused(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->validContactForm()->call('submit')->assertDispatched('notify', type: 'success');
        }

        $this->validContactForm()->call('submit')->assertDispatched('notify', type: 'danger');

        $this->assertCount(9, resolve(Mailer::class)->getSymfonyTransport()->messages());
    }

    private function validContactForm(): Testable
    {
        return Livewire::test(ContactForm::class)
            ->set('name', 'Teszt Elek')
            ->set('email', 'teszt.elek@example.com')
            ->set('phone', '+36 30 123 4567')
            ->set('contact_subject', 'Egyéb')
            ->set('message', 'Érdekelne az iroda.')
            ->set('privacy', true);
    }
}
