{{--
    How data is protected, and the breach notice the National Privacy Commission's rules require (P3-R21). Only what the code does is
    stated: HTTPS with HSTS and hashed passwords (Phase 1), two-factor sign-in and passkeys, and accounts that only their owner can see.
--}}
<x-legal.section id="security" :title="__('Keeping your data safe')">
    <p>{{ __('Bookflix is served only over HTTPS. Passwords are stored as one-way hashes, never as text, and you can add two-factor sign-in or a passkey. Your profile, library, collections, uploaded books and exports are private to your account.') }}</p>
    <p>{{ __('If a breach of personal data is likely to put you at real risk of serious harm, Bookflix will tell you and the National Privacy Commission within 72 hours of learning about it, as the Commission\'s rules require.') }}</p>
</x-legal.section>
