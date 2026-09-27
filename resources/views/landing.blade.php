<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KADEFinance - Microfinance Management System</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Lora:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
</head>
<body class="kf-landing">
    <!-- Header -->
    <header class="kf-header">
        <div class="kf-wrap kf-header-inner">
            <a href="#" class="kf-header-logo">
                <img src="/images/icon_gold.svg" alt="" class="kf-logo-icon" width="30" height="30">
                <span class="kf-logo-word"><span class="kf-logo-a">KADE</span><span class="kf-logo-b">Finance</span></span>
            </a>
            <nav class="kf-nav">
                <a href="#features">Features</a>
                <a href="#solutions">Solutions</a>
                <a href="#pricing">Pricing</a>
                <a href="#about">About</a>
                <a href="{{ route('login') }}" class="kf-button kf-button-burgundy">Sign In</a>
            </nav>
            <button class="kf-burger" aria-expanded="false" aria-label="Menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </div>
    </header>

    <!-- Mobile Menu -->
    <div class="kf-menu" data-open="false">
        <nav>
            <a href="#features">Features</a>
            <a href="#solutions">Solutions</a>
            <a href="#pricing">Pricing</a>
            <a href="#about">About</a>
        </nav>
        <div class="kf-menu-foot">
            <a href="{{ route('login') }}">Sign In</a>
            <a href="/register" class="kf-button kf-button-burgundy">Get Started</a>
        </div>
    </div>

    <!-- Hero Section -->
    <section class="kf-hero">
        <div class="kf-wrap kf-hero-grid">
            <div class="kf-hero-copy">
                <div class="kf-eyebrow">
                    <span class="kf-status-dot"></span>
                    Trusted by 500+ Institutions
                </div>
                <h1>Complete Microfinance <span>Management Solution</span></h1>
                <p class="kf-lead">
                    Streamline loans, savings, client management, accounting, and compliance in one powerful platform. Built for modern microfinance institutions.
                </p>
                <div class="kf-hero-actions">
                    <a href="/register" class="kf-button kf-button-burgundy">Start Free Trial</a>
                    <a href="#features" class="kf-button kf-button-gold">Explore Features</a>
                </div>
                <div class="kf-hero-assurances">
                    <span><i class="fas fa-check-circle"></i> No credit card required</span>
                    <span><i class="fas fa-check-circle"></i> 14-day free trial</span>
                    <span><i class="fas fa-check-circle"></i> Bank-level security</span>
                </div>
            </div>
            <div class="kf-hero-product">
                <div class="kf-demo-label">
                    <span class="kf-status-dot"></span>
                    Live Dashboard Preview
                </div>
                <div class="kf-hero-dashboard">
                    <div class="kf-dashboard-header">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 32px; height: 32px; background: linear-gradient(135deg, #800020, #630018); border-radius: 8px; display: grid; place-items: center; color: #e8b44c;">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <div>
                                <strong style="font-size: 14px;">Portfolio Overview</strong>
                                <small style="color: var(--kf-muted);">Real-time metrics</small>
                            </div>
                        </div>
                        <i class="fas fa-ellipsis-h" style="color: var(--kf-muted);"></i>
                    </div>
                    <div class="kf-dashboard-body">
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;">
                            <div style="background: #fff; padding: 16px; border-radius: 8px; border: 1px solid #e4e7dd;">
                                <small style="color: var(--kf-muted); font-size: 11px;">Total Portfolio</small>
                                <strong style="font-size: 24px; color: #800020; display: block; margin-top: 4px;">TZS 2.4B</strong>
                                <span style="font-size: 10px; color: #2d5f3e;"><i class="fas fa-arrow-up"></i> 12.5%</span>
                            </div>
                            <div style="background: #fff; padding: 16px; border-radius: 8px; border: 1px solid #e4e7dd;">
                                <small style="color: var(--kf-muted); font-size: 11px;">Active Loans</small>
                                <strong style="font-size: 24px; color: #800020; display: block; margin-top: 4px;">1,847</strong>
                                <span style="font-size: 10px; color: #2d5f3e;"><i class="fas fa-arrow-up"></i> 8.3%</span>
                            </div>
                            <div style="background: #fff; padding: 16px; border-radius: 8px; border: 1px solid #e4e7dd;">
                                <small style="color: var(--kf-muted); font-size: 11px;">PAR Ratio</small>
                                <strong style="font-size: 24px; color: #800020; display: block; margin-top: 4px;">3.2%</strong>
                                <span style="font-size: 10px; color: #2d5f3e;"><i class="fas fa-arrow-down"></i> 0.8%</span>
                            </div>
                        </div>
                        <div style="background: #fff; padding: 16px; border-radius: 8px; border: 1px solid #e4e7dd;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                <strong style="font-size: 13px;">Loan Performance</strong>
                                <small style="color: var(--kf-muted);">Last 6 months</small>
                            </div>
                            <div style="height: 80px; background: linear-gradient(180deg, #f6c6d0 0%, #fff 100%); border-radius: 6px; display: flex; align-items: flex-end; gap: 8px; padding: 8px;">
                                <div style="flex: 1; background: #800020; border-radius: 4px; height: 60%;"></div>
                                <div style="flex: 1; background: #800020; border-radius: 4px; height: 75%;"></div>
                                <div style="flex: 1; background: #800020; border-radius: 4px; height: 65%;"></div>
                                <div style="flex: 1; background: #800020; border-radius: 4px; height: 85%;"></div>
                                <div style="flex: 1; background: #800020; border-radius: 4px; height: 90%;"></div>
                                <div style="flex: 1; background: #e8b44c; border-radius: 4px; height: 95%;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Story Section -->
    <section class="kf-story" id="features">
        <div class="kf-wrap">
            <div class="kf-section-head">
                <div>
                    <div class="kf-eyebrow">How It Works</div>
                    <h2>Manage Your Entire Microfinance Operation in One Place</h2>
                </div>
                <p>From client onboarding to loan disbursement, from savings management to regulatory compliance—everything flows seamlessly.</p>
            </div>
            
            <div class="kf-story-layout">
                <div class="kf-chapter">
                    <div class="kf-chapter-number">01 <span>/ 04</span></div>
                    <h3>Onboard Clients & Groups</h3>
                    <p>Register individual clients, create groups, and manage guarantors with our intuitive client management system. Capture all necessary information including KYC details, credit history, and group memberships.</p>
                    <a href="#" class="kf-chapter-link">
                        Learn about client management
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="kf-stage">
                    <div class="kf-stage-top">
                        <span>Client Profile</span>
                        <i class="fas fa-user-circle"></i>
                    </div>
                    <div class="kf-scene-viewport">
                        <div class="kf-scene-layer is-active">
                            <div style="background: #fff; border-radius: 8px; padding: 16px; border: 1px solid #e4e7dd;">
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                                    <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #800020, #630018); border-radius: 50%; display: grid; place-items: center; color: #e8b44c; font-size: 18px;">JM</div>
                                    <div>
                                        <strong style="font-size: 14px;">John Mwangi</strong>
                                        <small style="color: var(--kf-muted); display: block;">Client ID: CLI-001847</small>
                                    </div>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 12px;">
                                    <div>
                                        <small style="color: var(--kf-muted);">Phone</small>
                                        <strong>+255 712 345 678</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Status</small>
                                        <strong style="color: #2d5f3e;">Active</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Group</small>
                                        <strong>Ushindi Group</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Center</small>
                                        <strong>Dar es Salaam Central</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="kf-story-layout">
                <div class="kf-chapter">
                    <div class="kf-chapter-number">02 <span>/ 04</span></div>
                    <h3>Process Loan Applications</h3>
                    <p>Streamline loan applications with customizable loan products, automated credit assessments, and instant approval workflows. Generate repayment schedules and disburse funds directly to client accounts.</p>
                    <a href="#" class="kf-chapter-link">
                        Explore loan management
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="kf-stage">
                    <div class="kf-stage-top">
                        <span>Loan Application</span>
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <div class="kf-scene-viewport">
                        <div class="kf-scene-layer is-active">
                            <div style="background: #fff; border-radius: 8px; padding: 16px; border: 1px solid #e4e7dd;">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 12px;">
                                    <strong style="font-size: 14px;">Business Loan Application</strong>
                                    <span style="font-size: 11px; background: #eef2e9; color: #2d5f3e; padding: 4px 8px; border-radius: 4px;">Pending Approval</span>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 12px; margin-bottom: 16px;">
                                    <div>
                                        <small style="color: var(--kf-muted);">Amount</small>
                                        <strong style="font-size: 16px; color: #800020;">TZS 5,000,000</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Term</small>
                                        <strong>12 months</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Interest Rate</small>
                                        <strong>18% p.a.</strong>
                                    </div>
                                    <div>
                                        <small style="color: var(--kf-muted);">Monthly Payment</small>
                                        <strong>TZS 458,333</strong>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 8px;">
                                    <button style="flex: 1; padding: 10px; background: #800020; color: #fff; border: none; border-radius: 6px; font-size: 12px;">Approve</button>
                                    <button style="flex: 1; padding: 10px; background: #e4e7dd; color: #242824; border: none; border-radius: 6px; font-size: 12px;">Review</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="kf-story-layout">
                <div class="kf-chapter">
                    <div class="kf-chapter-number">03 <span>/ 04</span></div>
                    <h3>Track Savings & Deposits</h3>
                    <p>Manage various savings products including regular savings, fixed deposits, and recurring deposits. Automate interest calculations and provide clients with transparent account statements.</p>
                    <a href="#" class="kf-chapter-link">
                        View savings features
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="kf-stage">
                    <div class="kf-stage-top">
                        <span>Savings Account</span>
                        <i class="fas fa-piggy-bank"></i>
                    </div>
                    <div class="kf-scene-viewport">
                        <div class="kf-scene-layer is-active">
                            <div style="background: #fff; border-radius: 8px; padding: 16px; border: 1px solid #e4e7dd;">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 12px;">
                                    <strong style="font-size: 14px;">Regular Savings Account</strong>
                                    <span style="font-size: 11px; background: #eef2e9; color: #2d5f3e; padding: 4px 8px; border-radius: 4px;">Active</span>
                                </div>
                                <div style="text-align: center; padding: 20px 0; margin-bottom: 16px;">
                                    <small style="color: var(--kf-muted);">Current Balance</small>
                                    <strong style="font-size: 28px; color: #800020;">TZS 1,250,000</strong>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 11px;">
                                    <div style="background: #f6f5f5; padding: 8px; border-radius: 4px;">
                                        <small style="color: var(--kf-muted);">Total Deposits</small>
                                        <strong>TZS 2,500,000</strong>
                                    </div>
                                    <div style="background: #f6f5f5; padding: 8px; border-radius: 4px;">
                                        <small style="color: var(--kf-muted);">Total Withdrawals</small>
                                        <strong>TZS 1,250,000</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="kf-story-layout">
                <div class="kf-chapter">
                    <div class="kf-chapter-number">04 <span>/ 04</span></div>
                    <h3>Automated Accounting & Compliance</h3>
                    <p>Generate financial statements, manage chart of accounts, and ensure regulatory compliance with BOT reporting. Automated provisions, reconciliation, and audit trails keep you always audit-ready.</p>
                    <a href="#" class="kf-chapter-link">
                        Discover compliance tools
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="kf-stage">
                    <div class="kf-stage-top">
                        <span>Financial Reports</span>
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <div class="kf-scene-viewport">
                        <div class="kf-scene-layer is-active">
                            <div style="background: #fff; border-radius: 8px; padding: 16px; border: 1px solid #e4e7dd;">
                                <div style="display: flex; gap: 8px; margin-bottom: 16px;">
                                    <span style="padding: 6px 12px; background: #800020; color: #fff; border-radius: 4px; font-size: 11px;">Income Statement</span>
                                    <span style="padding: 6px 12px; background: #e4e7dd; color: #242824; border-radius: 4px; font-size: 11px;">Balance Sheet</span>
                                    <span style="padding: 6px 12px; background: #e4e7dd; color: #242824; border-radius: 4px; font-size: 11px;">Cash Flow</span>
                                </div>
                                <div style="font-size: 12px;">
                                    <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e4e7dd;">
                                        <span>Interest Income</span>
                                        <strong>TZS 45,000,000</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e4e7dd;">
                                        <span>Fee Income</span>
                                        <strong>TZS 8,500,000</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e4e7dd;">
                                        <span>Operating Expenses</span>
                                        <strong style="color: #800020;">(TZS 28,000,000)</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; padding: 12px 0; background: #f6f5f5; border-radius: 4px; margin-top: 8px;">
                                        <strong>Net Income</strong>
                                        <strong style="color: #2d5f3e; font-size: 14px;">TZS 25,500,000</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Carousel -->
    <section class="kf-features" id="solutions">
        <div class="kf-wrap">
            <div class="kf-section-head">
                <div>
                    <div class="kf-eyebrow">Comprehensive Solutions</div>
                    <h2>Everything You Need to Run Your Microfinance Institution</h2>
                </div>
                <p>From client management to regulatory compliance, our platform covers every aspect of microfinance operations.</p>
            </div>

            <div class="kf-carousel">
                <div class="kf-carousel-track">
                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">01</span>
                            <img src="/images/img-people.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>Client Management</h3>
                            <div class="kf-card-rule"></div>
                            <p>Register and manage clients, groups, and guarantors with comprehensive profiles, KYC documentation, and credit history tracking.</p>
                        </div>
                    </div>

                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">02</span>
                            <img src="/images/img-loans.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>Loan Management</h3>
                            <div class="kf-card-rule"></div>
                            <p>End-to-end loan processing from application to repayment. Customizable products, automated scheduling, and flexible repayment options.</p>
                        </div>
                    </div>

                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">03</span>
                            <img src="/images/img-savings.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>Savings Products</h3>
                            <div class="kf-card-rule"></div>
                            <p>Multiple savings products including regular accounts, fixed deposits, and recurring deposits with automated interest calculations.</p>
                        </div>
                    </div>

                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">04</span>
                            <img src="/images/img-accounting.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>Accounting</h3>
                            <div class="kf-card-rule"></div>
                            <p>Full double-entry accounting with chart of accounts, journal entries, trial balance, income statements, and balance sheets.</p>
                        </div>
                    </div>

                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">05</span>
                            <img src="/images/img-security.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>Compliance</h3>
                            <div class="kf-card-rule"></div>
                            <p>Bank of Tanzania regulatory reporting, CTR/STR filings, dormant account management, and automated compliance checks.</p>
                        </div>
                    </div>

                    <div class="kf-card">
                        <div class="kf-card-visual">
                            <span class="kf-card-index">06</span>
                            <img src="/images/img-mobile.jpg" alt="" class="kf-card-img" loading="lazy">
                        </div>
                        <div class="kf-card-body">
                            <h3>VICOBA Management</h3>
                            <div class="kf-card-rule"></div>
                            <p>Specialized tools for Village Community Bank operations including group savings, social fund management, and share-out cycles.</p>
                        </div>
                    </div>
                </div>

                <div class="kf-carousel-controls">
                    <button class="kf-carousel-arrow" aria-label="Previous">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <div class="kf-carousel-dots"></div>
                    <button class="kf-carousel-arrow" aria-label="Next">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- Trust/Proof Section -->
    <section class="kf-proof">
        <div class="kf-wrap kf-proof-grid">
            <div>
                <div class="kf-eyebrow">
                    <span class="kf-status-dot"></span>
                    Trusted Across Tanzania
                </div>
                <h2>Join 500+ Microfinance Institutions Transforming Their Operations</h2>
                <p class="kf-proof-lead">
                    From small SACCOs to large microfinance banks, institutions trust KADEFinance to manage their operations efficiently and compliantly.
                </p>
                <div class="kf-trust">
                    <p>Why institutions choose us:</p>
                    <ul>
                        <li>
                            <i class="fas fa-check-circle"></i>
                            <span>Bank of Tanzania compliant reporting</span>
                        </li>
                        <li>
                            <i class="fas fa-check-circle"></i>
                            <span>Offline-capable for remote areas</span>
                        </li>
                        <li>
                            <i class="fas fa-check-circle"></i>
                            <span>Multi-branch and multi-institution support</span>
                        </li>
                        <li>
                            <i class="fas fa-check-circle"></i>
                            <span>Comprehensive audit trails</span>
                        </li>
                        <li>
                            <i class="fas fa-check-circle"></i>
                            <span>Dedicated local support team</span>
                        </li>
                    </ul>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div style="background: rgba(255,255,255,0.1); backdrop-filter: blur(10px); padding: 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.2);">
                    <strong style="font-size: 36px; color: #e8b44c; display: block;">500+</strong>
                    <span style="font-size: 14px; color: #bac4b6;">Active Institutions</span>
                </div>
                <div style="background: rgba(255,255,255,0.1); backdrop-filter: blur(10px); padding: 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.2);">
                    <strong style="font-size: 36px; color: #e8b44c; display: block;">2M+</strong>
                    <span style="font-size: 14px; color: #bac4b6;">Clients Managed</span>
                </div>
                <div style="background: rgba(255,255,255,0.1); backdrop-filter: blur(10px); padding: 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.2);">
                    <strong style="font-size: 36px; color: #e8b44c; display: block;">TZS 50B+</strong>
                    <span style="font-size: 14px; color: #bac4b6;">Portfolio Value</span>
                </div>
                <div style="background: rgba(255,255,255,0.1); backdrop-filter: blur(10px); padding: 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.2);">
                    <strong style="font-size: 36px; color: #e8b44c; display: block;">99.9%</strong>
                    <span style="font-size: 14px; color: #bac4b6;">Uptime</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Pricing Section -->
    <section class="kf-pricing" id="pricing">
        <div class="kf-wrap">
            <div class="kf-section-head" style="justify-content: center; text-align: center; flex-direction: column; align-items: center;">
                <div class="kf-eyebrow">Simple Pricing</div>
                <h2>Choose the Plan That Fits Your Institution</h2>
                <p style="text-align: center; max-width: 600px;">Flexible pricing based on your institution size and needs. All plans include core features and support.</p>
            </div>

            <div class="kf-plan-grid">
                <div class="kf-plan">
                    <h3>Starter</h3>
                    <p style="font-size: 14px; color: var(--kf-muted); margin-bottom: 8px;">For small MFIs</p>
                    <div class="kf-plan-price">
                        TZS 150,000<span>/month</span>
                    </div>
                    <ul>
                        <li><i class="fas fa-check"></i> Up to 500 clients</li>
                        <li><i class="fas fa-check"></i> Core loan & savings</li>
                        <li><i class="fas fa-check"></i> Basic accounting</li>
                        <li><i class="fas fa-check"></i> Email support</li>
                        <li><i class="fas fa-check"></i> 1 branch</li>
                    </ul>
                    <a href="/register" class="kf-button kf-button-burgundy" style="margin-top: 24px; width: 100%;">Get Started</a>
                </div>

                <div class="kf-plan kf-plan-popular">
                    <div class="kf-plan-badge">Most Popular</div>
                    <h3>Professional</h3>
                    <p style="font-size: 14px; color: var(--kf-muted); margin-bottom: 8px;">For growing institutions</p>
                    <div class="kf-plan-price">
                        TZS 450,000<span>/month</span>
                    </div>
                    <ul>
                        <li><i class="fas fa-check"></i> Up to 5,000 clients</li>
                        <li><i class="fas fa-check"></i> All loan products</li>
                        <li><i class="fas fa-check"></i> Full accounting suite</li>
                        <li><i class="fas fa-check"></i> BOT compliance reports</li>
                        <li><i class="fas fa-check"></i> Priority support</li>
                        <li><i class="fas fa-check"></i> 5 branches</li>
                    </ul>
                    <a href="/register" class="kf-button kf-button-burgundy" style="margin-top: 24px; width: 100%;">Get Started</a>
                </div>

                <div class="kf-plan">
                    <h3>Enterprise</h3>
                    <p style="font-size: 14px; color: var(--kf-muted); margin-bottom: 8px;">For large operations</p>
                    <div class="kf-plan-price">
                        Custom<span></span>
                    </div>
                    <ul>
                        <li><i class="fas fa-check"></i> Unlimited clients</li>
                        <li><i class="fas fa-check"></i> All features included</li>
                        <li><i class="fas fa-check"></i> Custom integrations</li>
                        <li><i class="fas fa-check"></i> Dedicated account manager</li>
                        <li><i class="fas fa-check"></i> On-premise option</li>
                        <li><i class="fas fa-check"></i> Unlimited branches</li>
                    </ul>
                    <a href="#" class="kf-button kf-button-gold" style="margin-top: 24px; width: 100%;">Contact Sales</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Final CTA -->
    <section class="kf-final-cta">
        <div class="kf-wrap">
            <h2>Ready to Transform Your Microfinance Operations?</h2>
            <p>Join hundreds of institutions across Tanzania who trust KADEFinance to manage their operations efficiently and compliantly.</p>
            <div class="kf-hero-actions">
                <a href="#" class="kf-button kf-button-burgundy">Start Your Free Trial</a>
                <a href="#" class="kf-button kf-button-gold">Schedule a Demo</a>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="kf-landing footer">
        <div class="kf-wrap">
            <div class="kf-footer-grid">
                <div class="kf-footer-brand">
                    <h3><img src="/images/icon_gold.svg" alt="KADEFinance" class="kf-logo-icon" width="30" height="30"><span class="kf-logo-word"><span class="kf-logo-a">KADE</span><span class="kf-logo-b">Finance</span></span></h3>
                    <p>Complete microfinance management solution built for Tanzanian institutions. Compliant, reliable, and easy to use.</p>
                </div>
                <div class="kf-footer-col">
                    <h4>Product</h4>
                    <ul>
                        <li><a href="#features">Features</a></li>
                        <li><a href="#pricing">Pricing</a></li>
                        <li><a href="#">Integrations</a></li>
                        <li><a href="#">Updates</a></li>
                    </ul>
                </div>
                <div class="kf-footer-col">
                    <h4>Company</h4>
                    <ul>
                        <li><a href="#about">About Us</a></li>
                        <li><a href="#">Careers</a></li>
                        <li><a href="#">Blog</a></li>
                        <li><a href="#">Contact</a></li>
                    </ul>
                </div>
                <div class="kf-footer-col">
                    <h4>Support</h4>
                    <ul>
                        <li><a href="#">Help Center</a></li>
                        <li><a href="#">Documentation</a></li>
                        <li><a href="#">Training</a></li>
                        <li><a href="#">Status</a></li>
                    </ul>
                </div>
            </div>
            <div class="kf-footer-bottom">
                <span>© 2024 KADEFinance. All rights reserved.</span>
                <div style="display: flex; gap: 20px;">
                    <a href="{{ route('privacy') }}">Privacy Policy</a>
                    <a href="{{ route('terms') }}">Terms of Service</a>
                </div>
            </div>
        </div>
    </footer>

    <script>
        // Mobile menu toggle
        const burger = document.querySelector('.kf-burger');
        const menu = document.querySelector('.kf-menu');
        
        burger.addEventListener('click', () => {
            const isOpen = burger.getAttribute('aria-expanded') === 'true';
            burger.setAttribute('aria-expanded', !isOpen);
            menu.setAttribute('data-open', !isOpen);
        });

        // Close menu when clicking a link
        menu.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                burger.setAttribute('aria-expanded', 'false');
                menu.setAttribute('data-open', 'false');
            });
        });

        // Carousel functionality
        // Fixed: card width is now measured from the actual rendered DOM
        // (the CSS sizes cards as a percentage, not a fixed 360px), and
        // everything recalculates on resize so it never drifts out of sync.
        const track = document.querySelector('.kf-carousel-track');
        const cards = Array.from(track.children);
        const prevBtn = document.querySelector('.kf-carousel-arrow:first-of-type');
        const nextBtn = document.querySelector('.kf-carousel-arrow:last-of-type');
        const dotsContainer = document.querySelector('.kf-carousel-dots');

        let currentGroup = 0;
        let cardsPerView = 3;
        let maxGroup = 0;

        function getCardStep() {
            // distance between the left edge of one card and the next,
            // including the flex gap
            if (cards.length < 2) return cards[0]?.offsetWidth || 0;
            return cards[1].offsetLeft - cards[0].offsetLeft;
        }

        function rebuildDots() {
            dotsContainer.innerHTML = '';
            for (let i = 0; i <= maxGroup; i++) {
                const dot = document.createElement('button');
                dot.setAttribute('aria-label', `Go to slide group ${i + 1}`);
                dot.addEventListener('click', () => {
                    currentGroup = i;
                    updateCarousel();
                });
                dotsContainer.appendChild(dot);
            }
        }

        function recalc() {
            const newCardsPerView = window.innerWidth > 959 ? 3 : window.innerWidth > 640 ? 2 : 1;
            const newMaxGroup = Math.max(0, Math.ceil(cards.length / newCardsPerView) - 1);
            if (newCardsPerView !== cardsPerView || newMaxGroup !== maxGroup || dotsContainer.children.length === 0) {
                cardsPerView = newCardsPerView;
                maxGroup = newMaxGroup;
                currentGroup = Math.min(currentGroup, maxGroup);
                rebuildDots();
            }
            updateCarousel();
        }

        function updateCarousel() {
            const step = getCardStep();
            const offset = Math.min(
                currentGroup * cardsPerView * step,
                Math.max(0, track.scrollWidth - track.clientWidth)
            );
            track.scrollTo({ left: offset, behavior: 'smooth' });

            Array.from(dotsContainer.children).forEach((dot, i) => dot.setAttribute('aria-current', i === currentGroup));
            prevBtn.disabled = currentGroup === 0;
            nextBtn.disabled = currentGroup >= maxGroup;
        }

        prevBtn.addEventListener('click', () => {
            if (currentGroup > 0) {
                currentGroup--;
                updateCarousel();
            }
        });

        nextBtn.addEventListener('click', () => {
            if (currentGroup < maxGroup) {
                currentGroup++;
                updateCarousel();
            }
        });

        window.addEventListener('resize', recalc);
        recalc();

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth' });
                }
            });
        });

        // Scene animations on scroll
        const observerOptions = {
            threshold: 0.5
        };

        const sceneObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-active');
                }
            });
        }, observerOptions);

        document.querySelectorAll('.kf-scene-layer').forEach(layer => {
            sceneObserver.observe(layer);
        });
    </script>
</body>
</html>