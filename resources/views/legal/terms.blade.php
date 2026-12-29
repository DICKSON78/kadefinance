@extends('layouts.public')

@section('title', 'Terms of Service - FedhaDesk')
@section('heading', 'Terms of Service')
@section('meta', 'Last updated: ' . date('F j, Y'))

@section('content')
<p>Welcome to FedhaDesk. By registering an institution and using the FedhaDesk platform ("the Service"),
   you agree to these Terms of Service. Please read them carefully.</p>

<h2>1. Acceptance of Terms</h2>
<p>By creating an account, signing up for a free trial, or otherwise using the Service, you confirm that you
   accept these terms and that you have the authority to bind the institution you register.</p>

<h2>2. The Service</h2>
<p>FedhaDesk is a cloud-based microfinance software platform that helps microfinance institutions, SACCOs and
   VICOBAs manage members, savings, loans, groups, centers, reporting and compliance. We may add, change or remove
   features from time to time.</p>

<h2>3. Registration and Accounts</h2>
<ul>
    <li>You must provide accurate, current and complete information during registration.</li>
    <li>Your administrator account is for the institution you register. You are responsible for safeguarding the credentials.</li>
    <li>You are responsible for all activity that occurs under your account.</li>
    <li>A single institution may register one administrator account during onboarding.</li>
</ul>

<h2>4. Free Trial</h2>
<p>New institutions receive a complimentary trial period (by default 5 days) at no charge. Trial features and limits
   are described on the pricing page. If you do not choose a paid plan before the trial ends, access may be limited
   until a plan is selected. Trial duration and availability may be changed at any time.</p>

<h2>5. Fees and Billing</h2>
<p>Paid plans are billed in Tanzanian Shillings (TZS) on the frequency published on the Billing page. Unless stated
   otherwise, plan fees are non-refundable. We may change plan pricing with reasonable notice. Payment processing is
   carried out through the channels published within the Service.</p>

<h2>6. Acceptable Use</h2>
<p>You agree not to misuse the Service, including: attempting to access other institutions' data, reverse engineering
   the platform, transmitting malware, or using the Service in violation of laws of the United Republic of Tanzania.</p>

<h2>7. Your Data</h2>
<p>You retain ownership of the data your institution enters into the Service. You are responsible for the accuracy,
   legality and confidentiality of that data, including personal data of your members, in accordance with applicable
   data protection laws. We process member data only to provide the Service to you, as described in our Privacy Policy.</p>

<h2>8. Availability and Support</h2>
<p>We aim to keep the Service available and reliable, but we do not guarantee uninterrupted availability. Support is
   provided through the channels published on the Service. Offline or "log" email delivery does not constitute a
   support channel.</p>

<h2>9. Termination</h2>
<p>You may stop using the Service at any time. We may suspend or terminate access for violation of these terms or for
   accounts engaged in fraudulent or unlawful activity. On termination, you may export your data during the closure
   period we make available.</p>

<h2>10. Limitation of Liability</h2>
<p>The Service is provided "as is". To the maximum extent permitted by law, FedhaDesk is not liable for indirect,
   incidental or consequential damages arising from the use of the Service.</p>

<h2>11. Changes to These Terms</h2>
<p>We may update these terms from time to time. Continued use of the Service after changes are published constitutes
   acceptance of the revised terms.</p>

<h2>12. Contact</h2>
<p>Questions about these terms can be directed to <a href="mailto:{{ config("app.support_email") }}">{{ config("app.support_email") }}</a>.</p>

<h2 id="photo-credits">13. Photo Credits</h2>
<p>Photo on the sign-in and registration pages, cropped and tinted: <a href="https://commons.wikimedia.org/wiki/File:TanzaniaTraditional_Market_02.jpg" target="_blank" rel="noopener">Tanzania Traditional Market 02</a>
   by Dieglop, <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener license">CC BY-SA 4.0</a>.</p>
@endsection
