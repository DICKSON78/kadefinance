@extends('layouts.public')

@section('title', 'Privacy Policy - FedhaDesk')
@section('heading', 'Privacy Policy')
@section('meta', 'Last updated: ' . date('F j, Y'))

@section('content')
<p>FedhaDesk ("we", "us") respects the privacy of microfinance institutions, their staff and their members.
   This policy explains what information we collect, how we use it, and the choices available to you.</p>

<h2>1. Information We Collect</h2>
<ul>
    <li><strong>Account information:</strong> name, email address, phone number and role details of administrator users.</li>
    <li><strong>Institution information:</strong> institution name, tier, TIN, BOT licence and registration details, branch addresses, regions and districts.</li>
    <li><strong>Member and operational data:</strong> members, groups, centers, savings, loans, repayments, and related records your institution enters into the Service.</li>
    <li><strong>Usage data:</strong> pages you access, actions you perform, IP address and browser information, captured in system and audit logs.</li>
</ul>

<h2>2. How We Use Information</h2>
<ul>
    <li>To provide, operate and secure the Service.</li>
    <li>To verify identities and prevent fraud or abuse.</li>
    <li>To communicate with you about your account, trial, billing and support.</li>
    <li>To improve the Service and its features.</li>
</ul>

<h2>3. Data Ownership</h2>
<p>Your institution's data belongs to your institution. We act as a processor of the member data your institution
   submits and do not sell that data to third parties.</p>

<h2>4. Confidentiality and Security</h2>
<p>We apply reasonable technical and organizational safeguards, including tenant isolation between institutions,
   encrypted transmission, and access logs. No method of transmission or storage is completely secure, and we cannot
   guarantee absolute security.</p>

<h2>5. Data Retention</h2>
<p>We retain account and transaction data while your subscription is active and for a reasonable period afterward to
   meet legal and auditing obligations. You may request deletion of your institution's data after termination.</p>

<h2>6. Email and Notifications</h2>
<p>We send service emails (welcome, verification, password reset, billing and repayment reminders). Depending on your
   configuration, some recipients may receive SMS. You can opt out of non-essential communication where supported.</p>

<h2>7. Sharing</h2>
<p>We do not share your personal data with third parties except: with your consent, to comply with legal obligations,
   or with service providers who help operate the platform (hosting, email delivery) under confidentiality agreements.</p>

<h2>8. Your Rights</h2>
<p>You may request access to, correction of, or deletion of personal data we hold about you. Requests can be sent to
   <a href="mailto:{{ config("app.support_email") }}">{{ config("app.support_email") }}</a>. We will respond within a reasonable time.</p>

<h2>9. Changes to This Policy</h2>
<p>We may update this policy periodically. Material changes will be reflected on this page with a new "last updated" date.</p>

<h2>10. Contact</h2>
<p>For privacy questions or concerns, contact us at
   <a href="mailto:{{ config("app.support_email") }}">{{ config("app.support_email") }}</a>.</p>
@endsection