{{--
    One shell for every transactional email.

    Deliberately plain HTML with inline styles: mail clients strip <style> blocks, ignore most of
    what a Tailwind build produces, and the app's CSS is not loaded here at all. The brand carries
    through the icon, the wordmark and the two colours, not through a layout that half the inboxes will
    discard anyway.

    The footer is the line a joiner reads. An email to a host passes its own, because a host is not
    paying anybody and "you pay your host directly" would be written to the person being paid.
--}}
@props(['footer' => 'joinr.ph never holds your money — you pay your host directly.'])
<div style="font-family: -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; color:#1F1C15; line-height:1.55; max-width:560px; margin:0 auto; padding:24px;">
    <p style="margin:0 0 24px;">
        <x-mail.wordmark />
    </p>

    {{ $slot }}

    <hr style="border:0; border-top:1px solid #E6E2D8; margin:28px 0 16px;">
    <p style="font-size:12px; color:#8A857A; margin:0;">
        {{ $footer }}
    </p>
</div>
