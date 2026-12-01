# MemorialLife — Recommended Security Controls (11 Slides | Pure Text & Explanations)

**Target System:** MemorialLife (Life Insurance & Member Management Portal)  
**Regulatory Alignment:** Philippine Data Privacy Act of 2012 (RA 10173)  
**Presentation Deck:** [presentation.html](file:///c:/xampp/htdocs/Final-Life/presentation.html)

---

### Slide 1: System Overview & Defense-in-Depth Strategy
* **System Scope:** MemorialLife is a web portal that manages sensitive life insurance plans, citizen registrations, family beneficiary networks, monthly membership payments, and memorial service claims.
* **The Core Risk:** Because the portal handles legally binding contracts, citizen identification documents, and financial dues, a security failure in any single area can compromise citizen privacy and result in heavy legal penalties under data privacy regulations.
* **Recommended Security Control:** Adopt a multi-layered Defense-in-Depth architecture where each component—user identity, session management, API endpoints, database storage, file handling, and server infrastructure—enforces its own independent security boundary.
* **Explanation:** Security must never depend on a single defensive barrier like a password. If an attacker bypasses the login screen, strong file permissions and database encryption must still prevent them from viewing citizen documents or altering financial records.

---

### Slide 2: Secure System Architecture & Multi-Tier Topology
* **System Scope:** The end-to-end technical architecture, trust boundaries, and defensive layers across client devices, edge network, identity/session management, application APIs, cryptographic storage, and forensic immutability.
* **The Core Risk:** Traditional web applications often rely on perimeter-only security (e.g., standard login). If an attacker finds a single vulnerability (such as SQL injection, broken access control, or stolen credentials), the entire database and all uploaded citizen identity files are immediately exposed.
* **The 5-Tier Secure Architecture:**
  1. **Tier 1 (Perimeter & Edge):** Strict HTTPS/TLS 1.3 encryption, Content Security Policy (`default-src 'self'`), `X-Frame-Options: SAMEORIGIN` (anti-clickjacking), `Referrer-Policy`, and hardened cookie flags (`HttpOnly`, `SameSite=Strict`, `Secure`).
  2. **Tier 2 (Identity & Access Management):** Stateful server-side rate limiting (`login_attempts` table, 5 failures = 15-min lockout), mandatory RFC 6238 TOTP 2FA for all administrators, inactivity session termination (15m admin / 30m member), and global session version revocation (`session_version`).
  3. **Tier 3 (Application & API Gateway):** Synchronizer CSRF tokens (`X-CSRF-Token`), origin and HTTP method whitelisting, OTP quotas (3 per day max, 60s cooldown enforced on IP + identifier), dynamic screen masking (`maskId`, `maskPhone`, `maskDob`), and production error masking suppressing technical database traces.
  4. **Tier 4 (Cryptographic Storage & Private Documents):** Field-Level Authenticated Encryption (AES-256-CBC + HMAC-SHA256 Encrypt-then-MAC) for citizen identity data; master keys stored in `storage/keys/` (`chmod 0600`) strictly outside the web root; authenticated document gateway (`api/view_document.php`) for streamed ID viewing; and deep binary magic-byte inspection blocking web shell uploads.
  5. **Tier 5 (Forensic Immutability & Audit):** Dedicated `audit_logs` protected by MySQL triggers that reject updates and require a permanent deletion record for approved deletes; structured JSON old-versus-new diffs; and environment configuration (`.env`) isolating database secrets.
* **Explanation:** A multi-tiered defense-in-depth model ensures zero-trust resilience. Even if an adversary compromises an administrative account or bypasses outer firewalls, encrypted database columns, private storage gateways, and immutable audit logs guarantee citizen privacy, prevent financial fraud, and ensure total compliance under RA 10173.

---

### Slide 3: Brute-Force Login Defense & Multi-Factor Authentication
* **System Scope:** Controls how members and system administrators authenticate and log into the web portal.
* **The Problem:** The current login lock mechanism tracks failed attempts inside temporary browser sessions. Automated attacker bots can easily erase their browser cookies between attempts, resetting the counter to zero and guessing passwords without ever getting locked out. In addition, administrators log in using only a password without secondary verification.
* **Recommended Security Control:**
  1. Move failed login tracking to a permanent server-side database record tied to the user's IP address and username, locking accounts for 15 minutes after 5 failed attempts.
  2. Implement Multi-Factor Authentication requiring a dynamic 6-digit code from an Authenticator mobile app for all administrator accounts.
  3. Automatically revoke and log out all active sessions whenever a user resets their password.
* **Explanation:** Storing login attempts on the server prevents attackers from bypassing lockouts by clearing browser cookies. Requiring an Authenticator app for administrators guarantees that even if an attacker steals an admin's password, they still cannot access the control panel without the physical phone.

---

### Slide 4: Session Hardening & Automatic Inactivity Logout
* **System Scope:** Maintains user login state across the web portal after authenticating while separating administrator privileges from member capabilities.
* **The Problem:** The browser cookies used to maintain sessions lack modern security instructions, leaving them vulnerable to theft if an attacker injects a script into the browser. Furthermore, user sessions never expire automatically, meaning an unattended computer or stolen laptop leaves the account permanently accessible.
* **Recommended Security Control:**
  1. Configure session cookies with strict browser flags that forbid web scripts from reading the cookie and ensure cookies are only transmitted across encrypted HTTPS connections.
  2. Issue a completely fresh session identifier immediately upon every successful login to eliminate session fixation risks.
  3. Enforce an automatic inactivity logout after 15 minutes of idle time for administrators and 30 minutes for regular members.
* **Explanation:** Restricting cookie access prevents malicious scripts from reading or copying session credentials. Automatically ending idle sessions ensures that staff who forget to log out on shared computers do not leave administrative privileges exposed to subsequent users.

---

### Slide 5: Cross-Site Request Forgery (CSRF) & API Protection
* **System Scope:** Governs all background data exchanges between the web browser and the server, such as recording payments or updating member approval status.
* **The Problem:** The server accepts requests based solely on the user's browser cookie. If a logged-in administrator visits a malicious website in another tab, that third-party website can silently trick the browser into sending requests to approve members or alter settings without the administrator knowing. In addition, raw database technical errors are printed on screen during connection issues.
* **Recommended Security Control:**
  1. Implement secret single-use verification tokens for every session that must accompany every data-altering action.
  2. Deploy a Content Security Policy that explicitly tells the browser which external scripts and sources are permitted to load.
  3. Replace all detailed technical database error messages with clean, generic failure notices for users while saving technical details in private server logs.
* **Explanation:** Because an outside website cannot read the secret verification token stored inside the application, any forged requests sent from third-party sites are immediately rejected. Hiding raw database errors prevents hackers from gathering clues about how the database is structured.

---

### Slide 6: Citizen Identity Protection & Data Privacy Compliance (RA 10173)
* **System Scope:** The storage and handling of citizen personal records, including government ID numbers, home addresses, phone numbers, birthplaces, religion, and family beneficiaries.
* **The Problem:** Sensitive identity data is currently stored as plain, readable text in the database. If a database backup is misplaced, stolen, or improperly copied, all citizen and beneficiary identities are exposed in clear text, violating the Philippine Data Privacy Act.
* **Recommended Security Control:**
  1. Encrypt sensitive identity columns (such as government ID numbers, contact numbers, and birth dates) at rest inside the database using strong encryption keys stored outside the web portal.
  2. Apply dynamic screen masking so sensitive numbers appear partially hidden on employee screens unless full access is explicitly authorized.
  3. Implement an automated data retention policy that purges abandoned or unverified registrations after 30 days.
* **Explanation:** Encrypting data at rest guarantees that even if an unauthorized person gets hold of the database file or disk drive, the personal information appears as unreadable scrambled text without the external master key, protecting the organization from catastrophic data leaks.

---

### Slide 7: Secure Storage for Government ID Images & Documents
* **System Scope:** The storage and retrieval of uploaded citizen verification files, such as valid government IDs and photos of residence proofs during registration.
* **The Problem:** Uploaded images are currently stored directly inside a publicly accessible web folder. Anyone who guesses or discovers the file naming pattern can directly download citizen ID cards through a web browser without logging in. Additionally, without strict server controls, an attacker could attempt to upload executable script files to take over the server.
* **Recommended Security Control:**
  1. Move all uploaded government IDs and verification documents into a private storage folder located completely outside the public web root.
  2. Require all file downloads and image views to pass through an authenticated gateway that verifies whether the requester is an administrator or the document owner.
  3. Disable all script execution permissions inside file storage directories so uploaded files can never run as programs.
  4. Inspect the internal binary structure of every uploaded file to verify it is genuinely an image before accepting it.
* **Explanation:** Storing documents outside the public web root means web browsers cannot load them directly by URL. Every single document view is forced through a security check that verifies identity and permissions, while disabling script execution guarantees that malicious uploaded files cannot run.

---

### Slide 8: Payment Verification & Financial Anti-Fraud Controls
* **System Scope:** The recording and verification of monthly membership dues and online payments made via GCash.
* **The Problem:** Members manually type in their GCash transaction reference numbers. Because the database does not enforce uniqueness on reference numbers, a dishonest member could submit the same receipt multiple times across different months or share one receipt among several members. Furthermore, a single staff member can manually approve payments without secondary checks.
* **Recommended Security Control:**
  1. Enforce a strict database rule that guarantees every GCash reference number can only be entered once in the entire system, automatically rejecting duplicates.
  2. Establish a dual-authorization process requiring two separate staff members (one reviewer and one supervisor) for fee waivers, penalty cancellations, or manual status adjustments.
  3. Transition toward automated payment gateway integrations that verify receipts directly using digitally signed transaction notices from the payment provider.
* **Explanation:** Enforcing unique transaction numbers creates an automatic defense against receipt recycling and duplicate claims. Dual-authorization ensures that no single rogue employee can fraudulently approve payments or waive fees without supervisor sign-off.

---

### Slide 9: Tamper-Proof Audit Logging & Accountability
* **System Scope:** The system log that tracks actions performed by members and administrators across the portal.
* **The Remaining Risk:** The current log may not capture exact "before and after" values for every modified record. A single administrator can delete a selected entry, so the immutable deletion record is necessary for accountability but does not prevent misuse by that administrator.
* **Recommended Security Control:**
  1. Keep audit logs append-only by default: reject updates and direct deletes, and allow an administrator to delete a selected entry only with a required reason and a permanent immutable deletion record.
  2. Record structured snapshots capturing both the old value and the new value whenever critical records (like member approval status or payment states) are changed.
  3. Log high-sensitivity actions, such as every time a staff member views or downloads a citizen's government ID card.
* **Explanation:** In forensic security, accountability relies on non-repudiation—the inability of an actor to deny their actions. Rejecting unrecorded changes and retaining immutable deletion details preserves accountability when an approved removal is necessary.

---

### Slide 10: Server Hardening & Secrets Management
* **System Scope:** The underlying server environment, web hosting software, database connection settings, and network communications.
* **The Problem:** Database passwords and sensitive connection parameters are written directly inside application code files. In local environments, default administrative accounts with blank passwords are often used. Furthermore, unencrypted network traffic allows login credentials to be intercepted across public networks.
* **Recommended Security Control:**
  1. Extract all database passwords and application keys into a dedicated environment configuration file stored safely outside the public website folder.
  2. Enforce strict HTTPS encryption across all pages and API endpoints so all traffic between user browsers and the server is encrypted.
  3. Replace the default root database account with a dedicated application account that only has access to the specific tables it needs to run.
  4. Turn off web server directory browsing so unauthorized visitors cannot see the list of files in server folders.
* **Explanation:** Removing passwords from application code ensures that sharing or backing up source code never exposes database access. Restricting database account permissions ensures that even if an attacker finds an application flaw, they cannot access other databases or modify server operating files.

---

### Slide 11: Implementation Roadmap & Incident Response
* **System Scope:** The strategic rollout plan to implement these controls without disrupting ongoing memorial plan operations.
* **The Phased Implementation Plan:**
  - **Phase 1: Immediate Launch Blockers (Weeks 1 to 2):**
    - Apply browser cookie security flags to stop session theft.
    - Move brute-force login tracking to the database to stop automated bot guessing.
    - Disable script execution in file upload folders to prevent web shell attacks.
    - Move database passwords out of code files and into an isolated environment file.
  - **Phase 2: Core Architecture Protections (Month 1):**
    - Move uploaded government IDs to private storage with authenticated viewing.
    - Add single-use verification tokens to all API requests to stop cross-site request forgery.
    - Enforce unique GCash reference numbers to prevent duplicate payment fraud.
    - Reject audit-log edits and unrecorded deletes; keep a permanent reason record for approved admin deletions.
  - **Phase 3: Governance & Full Compliance (Quarter 1):**
    - Implement strong field-level encryption for sensitive citizen identity records.
    - Enforce mobile Authenticator app two-factor login for all administrators.
    - Establish a formal 72-hour data breach notification protocol in compliance with the National Privacy Commission.
    - Set up automated, encrypted off-site database backups.
* **Explanation:** Prioritizing quick-to-implement, high-impact fixes in Phase 1 immediately protects the system against common internet threats, while complex items like encryption and formal regulatory protocols are methodically deployed in subsequent phases.
