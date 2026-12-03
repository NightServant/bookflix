{{--
    The law the policy follows and why Bookflix may use data under it (P3-R21): the lawful reasons of section 12 of the Data Privacy
    Act of 2012, mapped to what the inventory above keeps. The switches named here are the ones in Settings › Privacy.
--}}
<x-legal.section id="basis" :title="__('Why Bookflix may use your data')">
    <p>{{ __('Bookflix follows the Data Privacy Act of 2012 of the Philippines (Republic Act No. 10173) and the rules of the National Privacy Commission. Under that law, Bookflix uses your data only for these reasons:') }}</p>
    <ul class="list-disc space-y-2 ps-5">
        <li>{{ __('To give you the service you signed up for: your account, your library, reading, Ask and the other features you use.') }}</li>
        <li>{{ __('To recommend books from your activity, which is what Bookflix is for. Switch Personalization off in Settings › Privacy and Bookflix stops recording your activity.') }}</li>
        <li>{{ __('Because you turned it on: AI explanations, and mature and adult titles. Turn either off in Settings › Privacy at any time.') }}</li>
        <li>{{ __('To keep Bookflix and your account safe, such as the security log and the limits on sign-in attempts, and when the law requires it.') }}</li>
    </ul>
    <p>{{ __('Bookflix does not ask for sensitive personal information, such as your health, beliefs or government ID numbers. If you write about something like that in Ask or in a review, it is kept only as part of what you wrote, is used for nothing else, and is deleted when you delete that conversation or review.') }}</p>
    <p>{{ __('If you are under 18, use Bookflix only with the permission of a parent or guardian.') }}</p>
</x-legal.section>
