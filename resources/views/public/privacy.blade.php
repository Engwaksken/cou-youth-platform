@extends('public.layout')

@section('title', 'Privacy Policy')

@section('content')
<section class="hero">
    <h1>Privacy Policy</h1>
    <p>Effective 1 December 2026. This policy covers the COU Youth Platform website and the COU Youth Platform mobile app for Android and iOS.</p>
</section>

<article class="card legal">
    <h2>Who we are</h2>
    <p>The COU Youth Platform is run by the Church of Uganda Youth Ministry ("we", "us"). We process personal data in line with the Uganda Data Protection and Privacy Act, 2019.</p>

    <h2>Information we collect</h2>
    <ul>
        <li><strong>Account details:</strong> your name, email address, phone number, password (stored only in hashed form), date of birth, diocese or church unit, location and school or institution.</li>
        <li><strong>Profile:</strong> an optional profile photo and the interests and privacy choices you set.</li>
        <li><strong>Parent or guardian details:</strong> for members under 18, the guardian's name, relationship, phone number and email, and a record of their consent.</li>
        <li><strong>Participation:</strong> event registrations, life group membership, course progress, quiz results, certificates, survey answers and check-ins.</li>
        <li><strong>Messages you send us:</strong> prayer requests, safeguarding concerns, feedback and questions to the Youth Assistant.</li>
        <li><strong>Donations:</strong> the amount, campaign, mobile money number and payment status. We never see or store your mobile money PIN.</li>
        <li><strong>Device information:</strong> a push notification token, device name, and, if you turn on fingerprint or Face ID sign-in, a device key. Your fingerprint or face data never leaves your device.</li>
        <li><strong>Security logs:</strong> sign-in times, IP address and actions taken in the platform, used to protect accounts.</li>
    </ul>

    <h2>How we use it</h2>
    <ul>
        <li>To create and secure your account, including verification codes sent by SMS or email.</li>
        <li>To register you for events, groups and courses and to issue certificates.</li>
        <li>To send notifications you have chosen to receive.</li>
        <li>To process donations and send receipts.</li>
        <li>To respond to prayer requests and to keep young people safe under our safeguarding policy.</li>
        <li>To obtain and record parent or guardian consent for members under 18.</li>
    </ul>
    <p>We do not sell your personal data or use it for advertising.</p>

    <h2>Who we share it with</h2>
    <ul>
        <li><strong>Church leaders and administrators</strong> in your diocese, archdeaconry or parish, limited to what their role needs.</li>
        <li><strong>Service providers</strong> that run parts of the platform for us: hosting, SMS and email delivery, Google Firebase (push notifications), mobile money providers such as MTN and Airtel (donations), and an AI provider that answers Youth Assistant questions. They may use the data only to provide that service.</li>
        <li><strong>Authorities</strong>, where the law requires it or where a child's safety is at risk.</li>
    </ul>
    <p>Your profile appears in the youth directory only if you turn that on in your privacy settings.</p>

    <h2>How long we keep it</h2>
    <p>We keep your data while your account is active. When you delete your account we remove your profile, photo, devices, registrations and other personal records. Donation records and safeguarding records may be kept, detached from your account, where the law or our safeguarding duties require it.</p>

    <h2>Your rights</h2>
    <p>You can view and update your details in your profile at any time. You can also ask for a copy of your data, ask us to correct it, or object to how we use it, by contacting us below.</p>

    <h2 id="delete">Deleting your account</h2>
    <p>You can delete your account at any time from the mobile app (<em>Profile &rarr; Delete account</em>) or on the <a href="{{ route('account.delete') }}">account deletion page</a>. Deletion is permanent.</p>

    <h2>Children</h2>
    <p>You must be at least 13 years old to create an account. The platform serves young people, including members under 18. For members under 18 we ask for a parent or guardian's consent before they can take part in activities such as events and groups.</p>

    <h2>Security</h2>
    <p>We use encrypted connections (HTTPS), hashed passwords, optional two-step sign-in and role-based access for staff.</p>

    <h2>Changes</h2>
    <p>If we change this policy we will update the effective date above and, for significant changes, tell you in the app.</p>

    <h2>Contact us</h2>
    <p>
        For privacy questions or requests:
        @if($supportEmail !== '')
            <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>.
        @else
            please contact the Church of Uganda Youth Ministry office.
        @endif
    </p>
</article>

<style>.legal{max-width:820px;margin:0 auto 40px;padding:28px}.legal h2{margin:26px 0 8px}.legal h2:first-child{margin-top:0}.legal ul{padding-left:20px;display:grid;gap:6px}.legal p,.legal li{line-height:1.6}</style>
@endsection
