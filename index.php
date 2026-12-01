<?php require_once __DIR__ . '/config.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(getCsrfToken()) ?>">
    <title>MEMORIAL INFORMATION SYSTEM</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet-control-geocoder/dist/Control.Geocoder.css" />
    <script src="https://unpkg.com/leaflet-control-geocoder/dist/Control.Geocoder.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="styles.css?v=4">
</head>
<body>

<!-- Toast Container -->
<div id="toastContainer"></div>

<!-- LANDING PAGE -->
<div id="landingWrapper" class="landing-container">
    <!-- Navbar -->
    <nav class="landing-nav">
        <div class="landing-brand">
            <img src="assets/officelogo.png" alt="Logo">
            <span>MEMORIAL INFORMATION SYSTEM</span>
        </div>
        <div class="landing-nav-links">
            <a href="#about">About</a>
            <a href="#benefits">Benefits</a>
            <a href="#terms">Terms</a>
            <button class="btn btn-outline btn-sm" onclick="showAuth('loginTab')">Login</button>
            <button class="btn btn-primary btn-sm" onclick="showAuth('registerTab')">Register</button>
        </div>
    </nav>

    <!-- Hero Section -->
    <header class="landing-hero">
        <div class="hero-content">
            <h1>Secure Your Family's Future with Dignity and Peace of Mind</h1>
            <p>A complete memorial care plan offering a seamless, worry-free process during difficult times. Guaranteed services worth ₱45,000.</p>
            <div class="hero-buttons">
                <button class="btn btn-primary" style="padding:14px 28px; font-size:1.1rem;" onclick="showAuth('registerTab')">Get Started Now</button>
                <button class="btn btn-outline" style="padding:14px 28px; font-size:1.1rem; background:rgba(255,255,255,0.1); color:white; border-color:rgba(255,255,255,0.3);" onclick="showAuth('loginTab')">Member Login</button>
            </div>
        </div>
    </header>

    <!-- About Section -->
    <section id="about" class="landing-section landing-bg-light">
        <div class="landing-container-inner">
            <div class="landing-section-title">
                <h2>About Us</h2>
                <p>Your trusted partner in memorial care & planning</p>
            </div>
            <div class="landing-about-grid">
                <div class="landing-about-text">
                    <p>The <strong>Memorial Information System</strong> is designed to provide families with comprehensive, worry-free memorial care. We believe that during times of loss, the last thing families should worry about is the financial and logistical burden of funeral arrangements.</p>
                    <p>By becoming a member, you secure a complete package of services that guarantees your loved ones will be treated with the utmost respect and dignity. Our system is built on transparency, reliability, and compassion.</p>
                </div>
                <div class="landing-about-features">
                    <div class="landing-feature-item">
                        <span class="landing-feature-icon">🛡️</span>
                        <div class="landing-feature-info">
                            <h4>Secure Planning</h4>
                            <p>Lock in today's prices and avoid inflation on memorial services.</p>
                        </div>
                    </div>
                    <div class="landing-feature-item">
                        <span class="landing-feature-icon">⏱️</span>
                        <div class="landing-feature-info">
                            <h4>1-Year Contestability</h4>
                            <p>Full package benefits unlock after just one year of active membership.</p>
                        </div>
                    </div>
                    <div class="landing-feature-item">
                        <span class="landing-feature-icon">📱</span>
                        <div class="landing-feature-info">
                            <h4>Easy Management</h4>
                            <p>Track your payments, manage beneficiaries, and request services online.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Benefits Section -->
    <section id="benefits" class="landing-section">
        <div class="landing-container-inner">
            <div class="landing-section-title">
                <h2>Memorial Package Inclusions</h2>
                <p>A comprehensive service package worth ₱45,000, guaranteed for eligible members.</p>
            </div>
            <div class="benefits-grid" id="landingBenefitsGrid">
                <!-- Dynamically populated from JS -->
            </div>
        </div>
    </section>

    <!-- Terms Section -->
    <section id="terms" class="landing-section landing-bg-light">
        <div class="landing-container-inner">
            <div class="landing-section-title">
                <h2>Terms and Conditions Overview</h2>
                <p>Important guidelines to ensure smooth and clear service delivery.</p>
            </div>
            <div class="landing-terms-grid">
                <div class="landing-term-card">
                    <span class="landing-term-number">1</span>
                    <h4>Payment Rules</h4>
                    <p>A missed payment requires double payment the following month. Failure to pay within 60 days causes the plan to lapse. Reinstatement requires a ₱100 fee.</p>
                </div>
                <div class="landing-term-card">
                    <span class="landing-term-number">2</span>
                    <h4>Forfeiture</h4>
                    <p>If payments stop and the plan isn't reinstated within six months, all previous payments are forfeited.</p>
                </div>
                <div class="landing-term-card">
                    <span class="landing-term-number">3</span>
                    <h4>Beneficiaries</h4>
                    <p>Only the declared beneficiary can claim benefits. Married members should declare their spouse; single members, their parents.</p>
                </div>
                <div class="landing-term-card">
                    <span class="landing-term-number">4</span>
                    <h4>Exclusive Service</h4>
                    <p>Services must be rendered by our authorized mortuary tie-up. Using another funeral parlor forfeits all benefits.</p>
                </div>
            </div>
            <div style="text-align:center; margin-top:30px;">
                <p style="font-size:0.9rem; color:var(--text-secondary);">For full terms and conditions, please review during registration.</p>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="landing-footer">
        <div class="landing-container-inner">
            <p>&copy; 2026 Memorial Information System. All rights reserved.</p>
        </div>
    </footer>
</div>

<!-- AUTH SCREEN -->
<div id="authWrapper" class="auth-container auth-no-map" style="display:none;">
    <div class="form-panel">
        <div class="form-inner">
            <div class="form-header">
                <div class="auth-logo-wrapper">
                    <img src="assets/officelogo.png" alt="MemorialLife Logo" class="auth-logo-img" onerror="this.style.display='none'">
                </div>
                <h2 class="form-logo">MEMORIAL INFORMATION SYSTEM</h2>
                <p class="form-subtitle">Your trusted partner in memorial care & planning</p>
            </div>
            <div class="form-tabs">
                <button class="tab-btn active" data-tab="loginTab">Login</button>
                <button class="tab-btn" data-tab="registerTab">Register</button>
            </div>
            <div id="loginTab" class="auth-form active-form">
                <div id="loginAlert" class="alert alert-error" style="display:none;"></div>
                <form id="loginFormElem">
                    <div class="form-group">
                        <label>👤 Username</label>
                        <input type="text" id="loginUsername" placeholder="Enter your username" required autocomplete="username">
                    </div>
                    <div class="form-group">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
                            <label style="margin-bottom:0;">🔒 Password</label>
                            <a href="#" id="forgotPasswordLink" class="forgot-password-link" onclick="openForgotPassword(event)">Forgot Password?</a>
                        </div>
                        <div class="password-input-wrapper">
                            <input type="password" id="loginPassword" data-password-field="true" placeholder="Enter your password" required autocomplete="current-password">
                            <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('loginPassword', this)" aria-label="Toggle password visibility" title="Show/Hide password">
                                <svg class="eye-icon eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-full" id="loginBtn">
                        <span class="btn-text">Sign In</span>
                        <span class="btn-loader" style="display:none;">⏳</span>
                    </button>
                    <div class="auth-aux-links" style="margin-top:16px; text-align:center; padding-top:14px; border-top:1px dashed #e2e8f0;">
                        <span style="font-size:0.875rem; color:var(--text-secondary);">Forgot your password? </span>
                        <a href="#" id="forgotPasswordLinkBottom" class="forgot-password-link" onclick="openForgotPassword(event)" style="font-size:0.875rem; font-weight:700; color:var(--accent); text-decoration:underline;">Click here to verify & reset with Gmail OTP</a>
                    </div>
                </form>
            </div>

            <!-- Forgot Password Section -->
            <div id="forgotTab" class="auth-form">
                <div class="forgot-header-wrap" style="margin-bottom: 18px;">
                    <button type="button" class="btn-back-link" onclick="switchAuthTab('loginTab')">
                        <span style="font-size: 1.1rem; line-height: 1;">&larr;</span> Back to Login
                    </button>
                    <h3 style="margin-top: 12px; font-size: 1.25rem; font-weight: 700; color: var(--text);">Forgot Password</h3>
                    <p style="font-size: 0.85rem; color: var(--text-secondary); margin-top: 4px; line-height: 1.4;">
                        Enter your registered Gmail address to receive a secure verification code to reset your password.
                    </p>
                </div>

                <div id="forgotAlert" class="alert" style="display:none;"></div>

                <!-- Step 1: Request OTP -->
                <div id="forgotStep1">
                    <form id="forgotSendOtpForm">
                        <div class="form-group">
                            <label>📧 Registered Gmail Address <span class="required">*</span></label>
                            <input type="email" id="forgotGmail" placeholder="yourname@gmail.com" required autocomplete="email">
                            <small class="form-hint">Must match the Gmail address registered to your account.</small>
                        </div>
                        <button type="submit" class="btn btn-primary btn-full" id="forgotSendOtpBtn">
                            <span class="btn-text">Send Verification Code to Gmail</span>
                            <span class="btn-loader" style="display:none;">⏳</span>
                        </button>
                    </form>
                </div>

                <!-- Step 2: Enter OTP & Set New Password -->
                <div id="forgotStep2" style="display:none;">
                    <form id="forgotResetForm">
                        <div class="form-group">
                            <label>✉️ Gmail Verification Code <span class="required">*</span></label>
                            <div style="display:flex; gap: 8px;">
                                <input type="text" id="forgotOtp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="6-digit code" required style="letter-spacing: 4px; font-weight: 700; font-size: 1.05rem; text-align: center;">
                                <button type="button" class="btn btn-outline" id="forgotResendOtpBtn" style="white-space: nowrap; font-size: 0.8rem; padding: 0 14px;">Resend Code</button>
                            </div>
                            <small class="form-hint" id="forgotOtpTargetHint">Check your inbox and spam folder for the 6-digit code.</small>
                        </div>

                        <div class="form-group">
                            <label>🔒 New Password <span class="required">*</span></label>
                            <div class="password-input-wrapper">
                                <input type="password" id="forgotNewPassword" data-password-field="true" placeholder="Enter new password (min. 16 characters)" required autocomplete="new-password">
                                <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('forgotNewPassword', this)" aria-label="Toggle password visibility" title="Show/Hide password">
                                    <svg class="eye-icon eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Live Password Requirements Checklist -->
                        <div class="password-requirements" id="forgotPwdReqs">
                            <p class="req-title">Password Requirements:</p>
                            <ul class="req-list">
                                <li id="req-len" class="req-item"><span class="req-icon">&bull;</span> At least 16 characters</li>
                                <li id="req-upper" class="req-item"><span class="req-icon">&bull;</span> At least 1 uppercase letter (A-Z)</li>
                                <li id="req-lower" class="req-item"><span class="req-icon">&bull;</span> At least 1 lowercase letter (a-z)</li>
                                <li id="req-num" class="req-item"><span class="req-icon">&bull;</span> At least 1 number (0-9)</li>
                                <li id="req-sym" class="req-item"><span class="req-icon">&bull;</span> At least 1 special character (!@#$%^&*...)</li>
                            </ul>
                        </div>

                        <div class="form-group" style="margin-top: 14px;">
                            <label>🔒 Confirm New Password <span class="required">*</span></label>
                            <div class="password-input-wrapper">
                                <input type="password" id="forgotConfirmPassword" data-password-field="true" placeholder="Re-enter new password" required autocomplete="new-password">
                                <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('forgotConfirmPassword', this)" aria-label="Toggle password visibility" title="Show/Hide password">
                                    <svg class="eye-icon eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </button>
                            </div>
                            <small id="forgotMatchHint" class="form-hint" style="margin-top: 4px; display: block;"></small>
                        </div>

                        <button type="submit" class="btn btn-primary btn-full" id="forgotSubmitBtn" style="margin-top: 10px;">
                            <span class="btn-text">Reset Password</span>
                            <span class="btn-loader" style="display:none;">⏳</span>
                        </button>
                    </form>
                </div>
            </div>
            <div id="registerTab" class="auth-form">
                <div id="regAlert" class="alert" style="display:none;"></div>
                <form id="registerFormElem">
                    <!-- Section: Principal Member -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">👤</span>
                            <h4>Principal Member</h4>
                        </div>
                        <div class="form-row form-row-3">
                            <div class="form-group"><label>Surname <span class="required">*</span></label><input type="text" id="regLastName" placeholder="Surname" required></div>
                            <div class="form-group"><label>First Name <span class="required">*</span></label><input type="text" id="regFirstName" placeholder="First Name" required></div>
                            <div class="form-group"><label>Middle Name</label><input type="text" id="regMiddleName" placeholder="Middle Name"></div>
                        </div>
                        <div class="form-row form-row-3">
                            <div class="form-group"><label>Nickname</label><input type="text" id="regNickname" placeholder="Nickname"></div>
                            <div class="form-group"><label>Sex <span class="required">*</span></label>
                                <select id="regSex" required><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option></select>
                            </div>
                            <div class="form-group"><label>Civil Status <span class="required">*</span></label>
                                <select id="regCivilStatus" required><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option><option value="Separated">Separated</option></select>
                            </div>
                        </div>
                    </div>

                    <!-- Section: Residence Address -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">🏠</span>
                            <h4>Residence Address</h4>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Purok/Street</label><input type="text" id="regResPurok" placeholder="Purok/Street"></div>
                            <div class="form-group"><label>Barangay</label><input type="text" id="regResBarangay" placeholder="Barangay"></div>
                        </div>
                        <div class="form-row form-row-3">
                            <div class="form-group"><label>Municipality/City</label><input type="text" id="regResMunCity" placeholder="Municipality/City"></div>
                            <div class="form-group"><label>Province</label><input type="text" id="regResProvince" placeholder="Province"></div>
                            <div class="form-group"><label>ID Type <span class="required">*</span></label><select id="regValidIdType" required><option value="">Select ID</option><option>Philippine Passport</option><option>Driver's License</option><option>PhilSys ID</option><option>SSS ID</option><option>UMID</option><option>Postal ID</option><option>Voter's ID</option><option>Other Government ID</option></select></div>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>ID Number <span class="required">*</span></label><input type="text" id="regValidId" placeholder="Valid ID Number" required></div>
                            <div class="form-group"><label>ID Picture <span class="required">*</span></label><input type="file" id="regValidIdImage" accept="image/jpeg,image/png,image/webp" required><small class="form-hint">JPG, PNG, or WebP, maximum 5 MB.</small></div>
                        </div>
                        <div class="form-group"><label>Residence Address Picture <span class="required">*</span></label><input type="file" id="regResidenceImage" accept="image/jpeg,image/png,image/webp" required><small class="form-hint">Upload a picture proving your residence, maximum 5 MB.</small></div>
                    </div>

                    <!-- Section: Birth Info -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">📅</span>
                            <h4>Birth Information</h4>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Birth Date <span class="required">*</span></label><input type="date" id="regDob" required></div>
                            <div class="form-group"><label>Age</label><input type="number" id="regAge" placeholder="Age" readonly></div>
                        </div>
                        <p class="reg-section-desc" style="margin-top:10px;margin-bottom:8px;font-weight:600;">Birth Place</p>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Purok/Street</label><input type="text" id="regBpPurok" placeholder="Purok/Street"></div>
                            <div class="form-group"><label>Barangay</label><input type="text" id="regBpBarangay" placeholder="Barangay"></div>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Municipality/City</label><input type="text" id="regBpMunCity" placeholder="Municipality/City"></div>
                            <div class="form-group"><label>Province</label><input type="text" id="regBpProvince" placeholder="Province"></div>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Occupation</label><input type="text" id="regOccupation" placeholder="Occupation"></div>
                            <div class="form-group"><label>Religion</label><input type="text" id="regReligion" placeholder="Religion"></div>
                        </div>
                    </div>

                    <!-- Section: Other Details -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">📋</span>
                            <h4>Other Details</h4>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Payor's Name</label><input type="text" id="regPayorName" placeholder="Payor's Name"></div>
                            <div class="form-group"><label>Age</label><input type="number" id="regPayorAge" placeholder="Age"></div>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Relation</label>
                                <select id="regPayorRelation"><option value="">Select</option><option value="Self">Self</option><option value="Spouse">Spouse</option><option value="Parent">Parent</option><option value="Child">Child</option><option value="Sibling">Sibling</option><option value="Other">Other</option></select>
                            </div>
                            <div class="form-group"><label>Contact No. <span class="required">*</span></label><input type="tel" id="regCellphone" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Please enter exactly 11 digits" placeholder="09171234567" required></div>
                        </div>
                        <p class="reg-section-desc" style="margin-top:10px;margin-bottom:8px;font-weight:600;">Collection Address</p>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Purok/Street</label><input type="text" id="regColPurok" placeholder="Purok/Street"></div>
                            <div class="form-group"><label>Barangay</label><input type="text" id="regColBarangay" placeholder="Barangay"></div>
                        </div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Municipality/City</label><input type="text" id="regColMunCity" placeholder="Municipality/City"></div>
                            <div class="form-group"><label>Province</label><input type="text" id="regColProvince" placeholder="Province"></div>
                        </div>
                        <div class="form-group">
                            <label>Plan Holder's Contact No.</label><input type="tel" id="regPlanHolderContact" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Please enter exactly 11 digits" placeholder="09171234567">
                        </div>
                    </div>

                    <!-- Section: Account Credentials -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">🔐</span>
                            <h4>Account Credentials</h4>
                        </div>
                        <div class="form-group"><label>Gmail <span class="required">*</span></label><input type="email" id="regGmail" placeholder="yourname@gmail.com" required><small class="form-hint">Use a Gmail address you can access for verification.</small></div>
                        <div class="form-row form-row-2">
                            <div class="form-group"><label>Email OTP <span class="required">*</span></label><input type="text" id="regOtp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="6-digit code" required></div>
                            <div class="form-group" style="display:flex;align-items:flex-end;"><button type="button" class="btn btn-outline btn-full" id="sendOtpBtn">Send OTP to Gmail</button></div>
                        </div>
                        <div class="form-group"><label>Username <span class="required">*</span></label><input type="text" id="regUsername" placeholder="Choose a username" required autocomplete="username"></div>
                        <div class="form-group">
                            <label>Password <span class="required">*</span></label>
                            <div class="password-input-wrapper">
                                <input type="password" id="regPassword" data-password-field="true" minlength="16" pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{16,}" placeholder="At least 16 characters" required autocomplete="new-password">
                                <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('regPassword', this)" aria-label="Toggle password visibility" title="Show/Hide password">
                                    <svg class="eye-icon eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </button>
                            </div>
                            <small class="form-hint">Use uppercase, lowercase, a number, and a symbol.</small>
                        </div>
                    </div>

                    <!-- Section: Insurance Date -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">📅</span>
                            <h4>Insurance Avail Date</h4>
                        </div>
                        <div class="form-group">
                            <label>Date of Availing Insurance <span class="required">*</span></label>
                            <input type="date" id="regInsuranceDate" required>
                            <small class="form-hint">Set to a past date (e.g. 2024) for testing contestability.</small>
                        </div>
                    </div>

                    <!-- Section: Member of the Family (Beneficiaries) -->
                    <div class="reg-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">👥</span>
                            <h4>Member of the Family <span class="reg-section-badge">Max 5</span></h4>
                        </div>
                        <p class="reg-section-desc">For married plan holders, the beneficiary should be the spouse.<br>For single plan holders, the beneficiary should be the parent(s).<br>Add up to 5 family members. At least 1 is required. All must be 18+.</p>

                        <div id="beneficiariesContainer">
                            <!-- Beneficiary 1 (required) -->
                            <div class="beneficiary-block" data-index="1">
                                <div class="beneficiary-header" onclick="toggleBeneficiary(1)">
                                    <span class="beneficiary-num">Family Member #1 <span class="required">*</span></span>
                                    <span class="beneficiary-toggle" id="bToggle1">▼</span>
                                </div>
                                <div class="beneficiary-body" id="bBody1">
                                    <div class="form-row form-row-3">
                                        <div class="form-group"><label>First Name <span class="required">*</span></label><input type="text" id="b1FirstName" placeholder="First Name" required></div>
                                        <div class="form-group"><label>Middle Name</label><input type="text" id="b1MiddleName" placeholder="Middle Name"></div>
                                        <div class="form-group"><label>Last Name <span class="required">*</span></label><input type="text" id="b1LastName" placeholder="Last Name" required></div>
                                    </div>
                                    <div class="form-row form-row-3">
                                        <div class="form-group"><label>Birth Date <span class="required">*</span></label><input type="date" id="b1Dob" required></div>
                                        <div class="form-group"><label>Age</label><input type="number" id="b1Age" placeholder="Age" readonly></div>
                                        <div class="form-group"><label>Relation <span class="required">*</span></label>
                                            <select id="b1Relation" required><option value="">Select</option><option value="Spouse">Spouse</option><option value="Parent">Parent</option><option value="Child">Child</option><option value="Sibling">Sibling</option><option value="Other">Other</option></select>
                                        </div>
                                    </div>
                                    <div class="form-row form-row-2">
                                        <div class="form-group"><label>Civil Status</label>
                                            <select id="b1CivilStatus"><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option><option value="Separated">Separated</option></select>
                                        </div>
                                        <div class="form-group"><label>Contact Number</label><input type="tel" id="b1Cellphone" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Please enter exactly 11 digits" placeholder="09171234567"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Beneficiary 2-5 (optional, collapsed) -->
                            <?php for ($i = 2; $i <= 5; $i++): ?>
                            <div class="beneficiary-block" data-index="<?= $i ?>">
                                <div class="beneficiary-header collapsed" onclick="toggleBeneficiary(<?= $i ?>)">
                                    <span class="beneficiary-num">Family Member #<?= $i ?> <span class="optional-tag">Optional</span></span>
                                    <span class="beneficiary-toggle" id="bToggle<?= $i ?>">▶</span>
                                </div>
                                <div class="beneficiary-body collapsed" id="bBody<?= $i ?>">
                                    <div class="form-row form-row-3">
                                        <div class="form-group"><label>First Name</label><input type="text" id="b<?= $i ?>FirstName" placeholder="First Name"></div>
                                        <div class="form-group"><label>Middle Name</label><input type="text" id="b<?= $i ?>MiddleName" placeholder="Middle Name"></div>
                                        <div class="form-group"><label>Last Name</label><input type="text" id="b<?= $i ?>LastName" placeholder="Last Name"></div>
                                    </div>
                                    <div class="form-row form-row-3">
                                        <div class="form-group"><label>Birth Date</label><input type="date" id="b<?= $i ?>Dob"></div>
                                        <div class="form-group"><label>Age</label><input type="number" id="b<?= $i ?>Age" placeholder="Age" readonly></div>
                                        <div class="form-group"><label>Relation</label>
                                            <select id="b<?= $i ?>Relation"><option value="">Select</option><option value="Spouse">Spouse</option><option value="Parent">Parent</option><option value="Child">Child</option><option value="Sibling">Sibling</option><option value="Other">Other</option></select>
                                        </div>
                                    </div>
                                    <div class="form-row form-row-2">
                                        <div class="form-group"><label>Civil Status</label>
                                            <select id="b<?= $i ?>CivilStatus"><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option><option value="Separated">Separated</option></select>
                                        </div>
                                        <div class="form-group"><label>Contact Number</label><input type="tel" id="b<?= $i ?>Cellphone" minlength="11" maxlength="11" pattern="[0-9]{11}" title="Please enter exactly 11 digits" placeholder="09171234567"></div>
                                    </div>
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <!-- Section: Terms & Conditions -->
                    <div class="reg-section terms-section">
                        <div class="reg-section-header">
                            <span class="reg-section-icon">📋</span>
                            <h4>Terms and Conditions</h4>
                        </div>
                        <div class="terms-container">
                            <div class="terms-scroll" id="termsContent">
                                <h5 class="terms-title">TERMS AND CONDITIONS:</h5>
                                <ol class="terms-list">
                                    <li>The <strong>PRINCIPAL MEMBER</strong> who fails to make a payment in one month must double their payment the following month. If a plan holder fails to make a payment within 60 days, their plan will lapse. To reinstate the plan, they must pay the overdue amount plus a <strong>₱100 reinstatement fee</strong>. All reinstated plans are subject to a new contestability period.</li>
                                    <li>If a <strong>PRINCIPAL MEMBER</strong> stops and fails to reinstate the plan within six months, all payments made will be <strong>forfeited</strong>.</li>
                                    <li>Should the deceased not fit our standard-size coffin, an additional charge will apply for a <strong>custom-made casket</strong>.</li>
                                    <li>The claimant of benefits should be the <strong>declared beneficiary only</strong>.</li>
                                    <li>Inclusions of the <strong>PRINCIPAL MEMBER</strong> who died before the contestability period:
                                        <ul>
                                            <li>All installments/payments made will be deducted from the sum of the chosen memorial package.</li>
                                            <li>Discount of <strong>₱10,000</strong>, viewing place set-up, complete deceased attire, tarpaulin, funeral bouquet, prayer vigil, and burial service.</li>
                                        </ul>
                                    </li>
                                    <li>Free <strong>15 km radius</strong> for pull-out and delivery of the cadaver from the place of origin to the viewing place.</li>
                                    <li>Memorial services must be rendered exclusively by the <strong>authorized mortuary tie-up</strong>. If it will be served by another funeral parlor, all benefits will be forfeited.</li>
                                </ol>
                            </div>
                        </div>
                        <label class="terms-agree-label" id="termsAgreeLabel">
                            <input type="checkbox" id="termsAgree" required>
                            <span class="terms-checkmark"></span>
                            <span class="terms-agree-text">I have read, understood, and agree to the <strong>Terms and Conditions</strong> above. <span class="required">*</span></span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-full reg-submit-btn" id="regSubmitBtn" disabled>Submit</button>
                    <p class="reg-footer-note">By registering, you acknowledge that your application is subject to admin approval.</p>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- DASHBOARD -->
<div id="dashboardApp" style="display:none;">
    <div class="dashboard-wrapper">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-brand">
                    <img src="assets/officelogo.png" alt="MemorialLife Logo" class="sidebar-logo-square">
                </div>
                <button class="sidebar-toggle" id="sidebarToggle">☰</button>
            </div>
            <div class="sidebar-user">
                <div class="user-avatar" id="userAvatar" role="button" tabindex="0" aria-label="Change profile picture" title="Change profile picture">A</div>
                <input type="file" id="userAvatarUploadInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
                <div class="user-info">
                    <span class="user-name" id="userNameDisplay"></span>
                    <span class="user-role" id="roleBadge"></span>
                </div>
            </div>
            <nav class="sidebar-nav">
                <ul id="dynamicNav"></ul>
            </nav>
            <div class="sidebar-footer">
                <button class="btn-logout" onclick="logoutSystem()">🚪 Sign Out</button>
            </div>
        </aside>
        <!-- Floating Draggable Menu Button -->
        <button class="floating-menu-btn" id="mobileToggle" title="Drag to reposition">☰</button>
        <main class="main-area">
            <header class="top-bar">
                <div class="top-bar-left">
                    <h1 id="pageTitle">Dashboard</h1>
                </div>
                <div class="top-bar-right">
                    <span class="greeting" id="greetingText"></span>
                </div>
            </header>
            <div class="content-area" id="pageContent">
                <div class="loading-state"><div class="spinner"></div><p>Loading...</p></div>
            </div>
        </main>
    </div>
</div>

<!-- ADMIN 2FA CHALLENGE MODAL -->
<div id="admin2faModal" class="modal-overlay" style="display:none;">
    <div class="modal-box" style="max-width:440px; text-align:center; padding:30px;">
        <div style="font-size:3rem; margin-bottom:10px;">🔐</div>
        <h3 style="margin-bottom:6px;">Administrator 2FA Verification</h3>
        <p style="font-size:0.85rem; color:var(--text-secondary); margin-bottom:20px;">
            Open your Authenticator app (Google Authenticator, Microsoft Authenticator, or Authy) and enter your 6-digit security code.
        </p>
        <div id="admin2faAlert" class="alert alert-error" style="display:none; margin-bottom:14px; text-align:left;"></div>
        <form id="admin2faForm">
            <div class="form-group" style="margin-bottom:20px;">
                <input type="text" id="admin2faCode" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required
                    style="letter-spacing:8px; font-size:1.8rem; font-weight:800; text-align:center; padding:12px; border-radius:10px; border:2px solid var(--accent);">
            </div>
            <button type="submit" class="btn btn-primary btn-full" id="admin2faSubmitBtn" style="padding:12px; font-size:1rem;">
                <span class="btn-text">Verify & Sign In</span>
                <span class="btn-loader" style="display:none;">⏳</span>
            </button>
            <button type="button" class="btn btn-outline btn-full" style="margin-top:10px;" onclick="cancelAdmin2fa()">
                Cancel & Back to Login
            </button>
        </form>
    </div>
</div>

<!-- ADMIN 2FA SETUP MODAL -->
<div id="admin2faSetupModal" class="modal-overlay" style="display:none;">
    <div class="modal-box" style="max-width:500px; text-align:center; padding:30px; max-height:92vh; overflow-y:auto;">
        <div style="font-size:2.6rem; margin-bottom:8px;">🛡️</div>
        <h3 style="margin-bottom:6px;">Set Up Administrator 2FA</h3>
        <p style="font-size:0.85rem; color:var(--text-secondary); margin-bottom:16px;">
            Mandatory Security Control: Two-Factor Authentication is required for all administrative accounts.
        </p>
        <div id="admin2faSetupAlert" class="alert alert-error" style="display:none; margin-bottom:14px; text-align:left;"></div>
        
        <div style="background:#f8f6f1; border-radius:12px; padding:16px; margin-bottom:16px; border:1px solid #e5e2db;">
            <p style="font-size:0.82rem; font-weight:600; color:#1a2e22; margin-bottom:10px;">1. Scan this QR Code with your Authenticator App:</p>
            <div id="admin2faQrWrap" style="display:inline-block; padding:10px; background:white; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.08);">
                <img id="admin2faQrImg" src="" alt="2FA QR Code" style="width:180px; height:180px; display:block;">
            </div>
            <p style="font-size:0.8rem; color:#666; margin-top:10px; margin-bottom:6px;">Or manually enter this secret key:</p>
            <div style="display:flex; justify-content:center; align-items:center; gap:8px;">
                <code id="admin2faSecretText" style="font-size:1rem; font-weight:700; background:#e8f4fc; color:#1a5276; padding:6px 12px; border-radius:6px; letter-spacing:2px;"></code>
                <button type="button" class="btn btn-outline btn-xs" onclick="copyTotpSecret()">📋 Copy</button>
            </div>
        </div>

        <form id="admin2faSetupForm">
            <p style="font-size:0.85rem; font-weight:600; margin-bottom:8px;">2. Enter the 6-digit code shown in your app to activate:</p>
            <div class="form-group" style="margin-bottom:16px;">
                <input type="text" id="admin2faSetupCode" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="6-digit code" required
                    style="letter-spacing:6px; font-size:1.4rem; font-weight:700; text-align:center; padding:10px; border:2px solid var(--accent); border-radius:8px;">
            </div>
            <button type="submit" class="btn btn-primary btn-full" id="admin2faSetupSubmitBtn" style="padding:12px; font-size:1rem;">
                <span class="btn-text">Activate 2FA & Complete Login</span>
                <span class="btn-loader" style="display:none;">⏳</span>
            </button>
            <button type="button" class="btn btn-outline btn-full" style="margin-top:10px;" onclick="cancelAdmin2fa()">
                Cancel
            </button>
        </form>
    </div>
</div>

<!-- INACTIVITY WARNING MODAL -->
<div id="inactivityModal" class="modal-overlay" style="display:none; z-index:99999;">
    <div class="modal-box" style="max-width:400px; text-align:center; padding:26px;">
        <div style="font-size:2.8rem; margin-bottom:10px;">⏳</div>
        <h3 style="margin-bottom:6px;">Session Inactivity Notice</h3>
        <p style="font-size:0.88rem; color:var(--text-secondary); margin-bottom:16px;">
            You have been inactive. For your security, your session will automatically sign out in:
        </p>
        <div id="inactivityTimerDisplay" style="font-size:2rem; font-weight:800; color:#dc2626; margin-bottom:20px; font-family:monospace;">
            60s
        </div>
        <div style="display:flex; gap:10px;">
            <button type="button" class="btn btn-primary btn-full" onclick="staySignedIn()">
                Stay Signed In
            </button>
            <button type="button" class="btn btn-outline btn-full" onclick="logoutSystem()">
                Sign Out Now
            </button>
        </div>
    </div>
</div>

<!-- IMAGE ZOOM / INSPECTION MODAL -->
<div id="imageZoomModal" class="modal-overlay" style="display:none; z-index:999999;" onclick="closeImageZoom(event)">
    <div style="position:relative; max-width:90vw; max-height:90vh; background:rgba(0,0,0,0.85); border-radius:12px; padding:16px; display:flex; flex-direction:column; align-items:center;">
        <div style="position:absolute; top:12px; right:14px; display:flex; gap:10px; z-index:10;">
            <button type="button" class="btn btn-sm btn-outline" style="background:rgba(255,255,255,0.2); color:white; border-color:white;" onclick="closeImageZoomDirect()">✕ Close</button>
        </div>
        <h4 id="zoomModalTitle" style="color:white; margin:0 0 12px; font-size:1.1rem; text-align:center;">Citizen Document View</h4>
        <div style="overflow:auto; max-height:calc(90vh - 80px); display:flex; justify-content:center; align-items:center;">
            <img id="zoomedImageElem" src="" alt="Citizen Document Preview" style="max-width:100%; max-height:80vh; object-fit:contain; border-radius:6px; box-shadow:0 8px 32px rgba(0,0,0,0.5);">
        </div>
    </div>
</div>

<script src="app.js?v=7"></script>
</body>
</html>