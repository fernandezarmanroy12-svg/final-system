function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[character]);
}

function getPaymentMethodLabel(payment) {
    const method = String(payment?.payment_method || '—').toUpperCase();
    const details = payment?.payment_method_details;

    return method === 'OTHER' && details ? `${method} — ${details}` : method;
}

// ============= ANTI-INSPECT & ANTI-TAMPER DEFENSE =============
(function() {
    function showSecurityNotice(msg) {
        let box = document.getElementById('secNoticeToast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'secNoticeToast';
            box.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#b91c1c;color:#ffffff;padding:12px 24px;border-radius:30px;font-size:0.88rem;font-weight:700;box-shadow:0 8px 24px rgba(185,28,28,0.5);z-index:9999999;display:flex;align-items:center;gap:10px;pointer-events:none;transition:opacity 0.25s ease;';
            (document.body || document.documentElement).appendChild(box);
        }
        box.innerHTML = `<span>🛡️</span> <span>${msg}</span>`;
        box.style.opacity = '1';
        clearTimeout(box._timer);
        box._timer = setTimeout(() => {
            box.style.opacity = '0';
            setTimeout(() => { if (box && box.parentNode) box.parentNode.removeChild(box); }, 250);
        }, 2200);
    }

    // 1. Disable Right-Click Context Menu across entire page
    window.addEventListener('contextmenu', function(e) {
        e.preventDefault();
        e.stopPropagation();
        showSecurityNotice('Security Policy: Right-click element inspection is disabled.');
        return false;
    }, true);

    // 2. Block Developer Tools & Source Inspection Shortcuts (Windows, Mac, Linux)
    window.addEventListener('keydown', function(e) {
        const isCtrlOrMeta = e.ctrlKey || e.metaKey;
        const isShift = e.shiftKey;
        const isAlt = e.altKey;
        const key = (e.key || '').toUpperCase();
        const code = e.keyCode || 0;

        // F12
        if (code === 123 || key === 'F12') {
            e.preventDefault();
            e.stopPropagation();
            showSecurityNotice('Security Policy: Developer Tools are restricted.');
            return false;
        }

        // Ctrl+Shift+I / Cmd+Option+I (Inspect Element)
        // Ctrl+Shift+J / Cmd+Option+J (Console)
        // Ctrl+Shift+C / Cmd+Option+C (Element Inspector)
        // Ctrl+Shift+K (Firefox Console)
        // Ctrl+Shift+E (Network)
        if (
            (isCtrlOrMeta && isShift && (key === 'I' || key === 'J' || key === 'C' || key === 'K' || key === 'E' || code === 73 || code === 74 || code === 67 || code === 75 || code === 69)) ||
            (isCtrlOrMeta && isAlt && (key === 'I' || key === 'J' || key === 'C' || code === 73 || code === 74 || code === 67))
        ) {
            e.preventDefault();
            e.stopPropagation();
            showSecurityNotice('Security Policy: Inspect Element is disabled on this system.');
            return false;
        }

        // Ctrl+U / Cmd+Option+U (View Page Source)
        if ((isCtrlOrMeta && (key === 'U' || code === 85)) || (isCtrlOrMeta && isAlt && (key === 'U' || code === 85))) {
            e.preventDefault();
            e.stopPropagation();
            showSecurityNotice('Security Policy: Viewing page source is disabled.');
            return false;
        }

        // Ctrl+S / Cmd+S (Save Page)
        if (isCtrlOrMeta && (key === 'S' || code === 83)) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }

        // Shift+F10 or ContextMenu Key
        if ((isShift && (code === 121 || key === 'F10')) || key === 'CONTEXTMENU' || code === 93) {
            e.preventDefault();
            e.stopPropagation();
            showSecurityNotice('Security Policy: Context menu is disabled.');
            return false;
        }
    }, true);

    // 3. Prevent dragging images
    window.addEventListener('dragstart', function(e) {
        if (e.target && (e.target.tagName === 'IMG' || e.target.closest('img'))) {
            e.preventDefault();
            return false;
        }
    }, true);

    // 4. Console security notice
    try {
        console.clear();
        console.log('%cSTOP!', 'color: #dc2626; font-size: 32px; font-weight: 900;');
        console.log('%cThis browser feature is intended for authorized developers. Inspecting elements, modifying scripts, or attempting unauthorized access is strictly prohibited and logged under the Memorial Information System Security Policy.', 'font-size: 13px; color: #374151;');
    } catch (_) {}
})();

// ============= GLOBALS =============
let currentUser = null, authMap = null, adminMapInstance = null, officeMarker = null, mapImages = [];
let officeLocation = { lat: 14.5547, lng: 121.0244 };
const TILE = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const ATTR = 'Tiles &copy; Esri';

// Inactivity Session Tracker
let idleSeconds = 0;
let idleIntervalId = null;

function resetIdleTimer() {
    idleSeconds = 0;
    const modal = document.getElementById('inactivityModal');
    if (modal && modal.style.display !== 'none') {
        modal.style.display = 'none';
    }
}

function initInactivityTracker() {
    ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(evt => {
        window.addEventListener(evt, resetIdleTimer, { passive: true });
    });

    if (idleIntervalId) clearInterval(idleIntervalId);
    idleIntervalId = setInterval(() => {
        if (!currentUser) return;
        idleSeconds += 1;
        const isAdminUser = (currentUser.role === 'admin');
        const maxIdleSeconds = isAdminUser ? 900 : 1800; // 15m admin, 30m member
        const warningSeconds = maxIdleSeconds - 60; // 60s remaining

        if (idleSeconds >= maxIdleSeconds) {
            logoutSystem(true);
        } else if (idleSeconds >= warningSeconds) {
            const modal = document.getElementById('inactivityModal');
            const disp = document.getElementById('inactivityTimerDisplay');
            if (modal && disp) {
                modal.style.display = 'flex';
                disp.textContent = (maxIdleSeconds - idleSeconds) + 's';
            }
        }
    }, 1000);
}

window.staySignedIn = async function() {
    await api('api/get_csrf_token.php');
    resetIdleTimer();
    toast('Session renewed successfully.');
};

// Memorial package services data (8 inclusions worth ₱45,000)
const MEMORIAL_SERVICES = [
    { icon: '⚰️', name: 'Half-Glass Glossy Wooden Casket', desc: 'Premium half-glass glossy wooden casket with elegant finish', badge: 'INCLUDED' },
    { icon: '🎀', name: 'Complete Decoration', desc: 'Full chapel decoration with flowers, drapes, and lighting setup', badge: 'INCLUDED' },
    { icon: '👔', name: 'Complete Deceased Attire', desc: 'Complete outfit and preparation attire for the deceased', badge: 'INCLUDED' },
    { icon: '🖼️', name: 'Tarpaulin', desc: 'Custom memorial tarpaulin with photo layout and full-color printing', badge: 'INCLUDED' },
    { icon: '💐', name: 'Funeral Bouquet', desc: 'Beautiful floral arrangements and funeral bouquet display', badge: 'INCLUDED' },
    { icon: '🕯️', name: 'Prayer Vigil', desc: 'Prayer vigil with chapel accommodation for family and friends', badge: 'INCLUDED' },
    { icon: '⛪', name: 'Burial Services', desc: 'Complete burial service arrangements and coordination', badge: 'INCLUDED' },
    { icon: '🏥', name: 'Seven-Days Preservation', desc: 'Professional 7-day body preservation by licensed morticians', badge: '7 DAYS' }
];

function renderServiceCards(cardClass, elig) {
    const bgColor = (cardClass === 'unlocked' || elig) ? '#e8f5ed' : '#f8f6f1';
    const badgeBg = (cardClass === 'unlocked' || elig) ? 'var(--success)' : 'var(--accent)';
    return MEMORIAL_SERVICES.map(s => `
        <div class="benefit-card ${cardClass}" style="position:relative;">
            <div style="background:${bgColor};width:64px;height:64px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;font-size:1.8rem;">${s.icon}</div>
            <div style="background:${badgeBg};color:white;font-size:0.65rem;font-weight:700;padding:2px 10px;border-radius:20px;display:inline-block;margin-bottom:8px;letter-spacing:0.5px;">${s.badge}</div>
            <h5>${s.name}</h5>
            <p>${s.desc}</p>
        </div>
    `).join('');
}

// ============= HELPERS =============
function getCsrfTokenFromMeta() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : (sessionStorage.getItem('csrf_token') || '');
}

function updateCsrfToken(token) {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && token) {
        meta.setAttribute('content', token);
    }
}

async function api(url, method = 'GET', body = null) {
    const headers = { 'Content-Type': 'application/json' };
    const token = getCsrfTokenFromMeta();
    if (token && method !== 'GET') {
        headers['X-CSRF-Token'] = token;
    }
    const opt = { method, headers };
    if (body) {
        if (typeof body === 'object' && token && !body.csrf_token && method !== 'GET') {
            body.csrf_token = token;
        }
        opt.body = JSON.stringify(body);
    }
    const res = await fetch(url, opt);
    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
        const validationMessages = Object.values(data.errors || {}).flat();
        const firstValidationMessage = validationMessages.find(message => typeof message === 'string');

        if (firstValidationMessage) {
            data.message = firstValidationMessage;
        } else if (!data.message && !data.error) {
            data.message = `Request failed (HTTP ${res.status}). Please try again or contact the office.`;
        }
    }

    if (res.status === 401 && (data.session_invalidated || data.session_expired)) {
        toast(data.message || data.error || 'Session expired. Please sign in again.', 'error');
        logoutSystem(false);
        return data;
    }
    return data;
}

function toast(msg, type = 'success') {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.textContent = msg;
    document.getElementById('toastContainer').appendChild(t);
    setTimeout(() => t.remove(), 3500);
}

function getGreeting() {
    const h = new Date().getHours();
    return h < 12 ? 'Good Morning' : h < 18 ? 'Good Afternoon' : 'Good Evening';
}

window.filterTable = function(input) {
    const filter = input.value.toLowerCase();
    const tableWrap = input.closest('.table-card, .xl-spreadsheet');
    if (!tableWrap) return;
    const table = tableWrap.querySelector('table');
    if (!table) return;
    const rows = table.querySelectorAll('tbody tr');
    for (let i = 0; i < rows.length; i++) {
        const row = rows[i];
        if (row.classList.contains('xl-totals-row') || (row.cells.length === 1 && row.textContent.toLowerCase().includes('no'))) continue;
        const text = row.textContent.toLowerCase();
        row.style.display = text.indexOf(filter) > -1 ? '' : 'none';
    }
};

// ============= AUTH =============
window.showAuth = function(tab) {
    const landing = document.getElementById('landingWrapper');
    const auth = document.getElementById('authWrapper');
    if (landing) landing.style.display = 'none';
    if (auth) auth.style.display = 'flex';
    const btn = document.querySelector(`.tab-btn[data-tab="${tab}"]`);
    if (btn) btn.click();
    if (!authMap && document.getElementById('worldMap')) initAuthMap();
};

async function handleLogin(u, p) {
    try {
        const d = await api('api/login.php', 'POST', { username: u, password: p });
        updateCsrfToken(d.csrf_token);
        if (d.success) {
            // Admin 2FA Requirement Check
            if (d.requires_2fa) {
                window.pending2faUsername = u;
                document.getElementById('admin2faModal').style.display = 'flex';
                document.getElementById('admin2faAlert').style.display = 'none';
                document.getElementById('admin2faCode').value = '';
                setTimeout(() => document.getElementById('admin2faCode').focus(), 150);
                return 'requires_2fa';
            }
            if (d.requires_2fa_setup) {
                window.pending2faUsername = u;
                document.getElementById('admin2faSetupModal').style.display = 'flex';
                document.getElementById('admin2faSetupAlert').style.display = 'none';
                document.getElementById('admin2faSecretText').textContent = d.totp_secret || '';
                window.currentTotpSecret = d.totp_secret || '';
                const qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(d.totp_uri || '');
                document.getElementById('admin2faQrImg').src = qrUrl;
                document.getElementById('admin2faSetupCode').value = '';
                setTimeout(() => document.getElementById('admin2faSetupCode').focus(), 150);
                return 'requires_2fa_setup';
            }

            currentUser = { role: d.role, memberId: d.member_id, username: u };
            sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
            initInactivityTracker();
            return true;
        }

        window.lastLoginError = d.message || 'Invalid username or password';
        return false;
    } catch (e) {
        window.lastLoginError = 'An error occurred during sign in. Please try again.';
        return false;
    }
}

async function logoutSystem(isExpired = false) {
    if (idleIntervalId) {
        clearInterval(idleIntervalId);
        idleIntervalId = null;
    }
    const modal = document.getElementById('inactivityModal');
    if (modal) modal.style.display = 'none';

    const logoutResponse = await api('api/logout.php', 'POST');
    updateCsrfToken(logoutResponse.csrf_token);
    sessionStorage.removeItem('currentUser');
    currentUser = null;
    document.getElementById('dashboardApp').style.display = 'none';
    document.getElementById('authWrapper').style.display = 'none';
    const landing = document.getElementById('landingWrapper');
    if (landing) landing.style.display = 'block';
    if (authMap) { authMap.remove(); authMap = null; }

    if (isExpired) {
        toast('Your session expired due to inactivity for security.', 'warning');
    }
}
window.logoutSystem = logoutSystem;

// Document Zoom Modal Handlers
window.showImageZoom = function(src, title) {
    const modal = document.getElementById('imageZoomModal');
    const img = document.getElementById('zoomedImageElem');
    const titleEl = document.getElementById('zoomModalTitle');
    if (!modal || !img) return;
    img.src = src;
    if (titleEl) titleEl.textContent = title || 'Citizen Document Verification';
    modal.style.display = 'flex';
};

window.closeImageZoomDirect = function() {
    const modal = document.getElementById('imageZoomModal');
    if (modal) modal.style.display = 'none';
};

window.closeImageZoom = function(e) {
    if (e.target.id === 'imageZoomModal') {
        e.target.style.display = 'none';
    }
};

window.cancelAdmin2fa = function() {
    document.getElementById('admin2faModal').style.display = 'none';
    document.getElementById('admin2faSetupModal').style.display = 'none';
    window.pending2faUsername = null;
    window.currentTotpSecret = null;
};

window.copyTotpSecret = function() {
    const text = document.getElementById('admin2faSecretText')?.textContent || window.currentTotpSecret || '';
    if (text) {
        navigator.clipboard.writeText(text).then(() => toast('2FA Secret Key copied!'));
    }
};

// ============= AUTH MAP =============
async function initAuthMap() {
    try {
        if (!document.getElementById('worldMap')) return;
        if (authMap) authMap.remove();
        const office = await api('api/get_office.php');
        authMap = L.map('worldMap').setView([office.lat, office.lng], 13);
        L.tileLayer(TILE, { attribution: ATTR }).addTo(authMap);
        // Office marker
        L.marker([office.lat, office.lng]).addTo(authMap).bindPopup(
            '<div style="text-align:center;font-weight:700;font-size:0.9rem;color:#1a2e22;">🏛️ MemorialLife Office</div>'
        );
        // Memorial image markers from Map & Location admin
        const imgs = await api('api/get_map_images.php');
        imgs.forEach(i => {
            const popup = '<div style="text-align:center;min-width:200px;max-width:250px;">' +
                '<img src="' + escapeHtml(i.image_path) + '" style="width:100%;border-radius:10px;margin-bottom:8px;box-shadow:0 2px 8px rgba(0,0,0,0.15);max-height:160px;object-fit:cover;" />' +
                '<div style="font-weight:700;font-size:0.92rem;color:#1a2e22;">' + escapeHtml(i.title) + '</div>' +
                (i.description ? '<div style="font-size:0.78rem;color:#6b6b6b;margin-top:3px;line-height:1.4;">' + escapeHtml(i.description) + '</div>' : '') +
                '</div>';
            L.marker([i.lat, i.lng]).addTo(authMap).bindPopup(popup, { maxWidth: 260 });
        });
        // Auto-open the first image marker if any, otherwise office
        if (imgs.length > 0) {
            // Find closest to office
            authMap.eachLayer(layer => {
                if (layer instanceof L.Marker && layer.getPopup()) {
                    const pos = layer.getLatLng();
                    if (pos.lat !== office.lat || pos.lng !== office.lng) {
                        layer.openPopup();
                    }
                }
            });
        }
    } catch (e) { console.error('Map init error:', e); }
}

// ============= NAV =============
function generateNav(isAdmin) {
    const items = isAdmin ? [
        ['adminDashboard', '📊', 'Dashboard'],
        ['adminPayments', '💳', 'Payment Tracking'],
        ['membersMgmt', '👥', 'Members'],
        ['serviceRequestsMgmt', '📋', 'Service Requests'],
        ['reportsAdmin', '📈', 'Reports'],
        ['auditLog', '🛡️', 'Logbook']
    ] : [
        ['memberDashboard', '📊', 'My Dashboard'],
        ['memberProfile', '👤', 'My Profile'],
        ['memberPayments', '📖', 'Payment Tracking Book'],
        ['memberServices', '🕯️', 'Request Service']
    ];
    document.getElementById('dynamicNav').innerHTML = items.map(([page, icon, label]) =>
        `<li><a href="#" data-page="${page}"><span class="nav-icon">${icon}</span><span>${label}</span></a></li>`
    ).join('');
    document.querySelectorAll('#dynamicNav a').forEach(a => {
        a.addEventListener('click', e => { e.preventDefault(); closeSidebar(); switchPage(a.dataset.page); });
    });
}
function setActiveNav(page) {
    document.querySelectorAll('#dynamicNav a').forEach(a => {
        a.classList.toggle('active', a.dataset.page === page);
    });
}

// ============= DASHBOARD SHOW =============
function renderUserAvatar() {
    const avatar = document.getElementById('userAvatar');
    if (!avatar || !currentUser) return;

    const fallbackInitial = currentUser.username.charAt(0).toUpperCase();
    avatar.replaceChildren();
    if (!currentUser.profile_image) {
        avatar.textContent = fallbackInitial;
        return;
    }

    const image = document.createElement('img');
    image.src = currentUser.profile_image;
    image.alt = 'Profile picture';
    image.className = 'user-avatar-img';
    image.style.width = '100%';
    image.style.height = '100%';
    image.addEventListener('error', () => {
        avatar.textContent = fallbackInitial;
    }, { once: true });
    avatar.appendChild(image);
}

async function uploadCurrentProfileImage(file) {
    if (file.size > 5 * 1024 * 1024) {
        throw new Error('Image must be 5 MB or smaller.');
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        throw new Error('Choose a JPG, PNG, or WebP image.');
    }

    const imageData = await new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error || new Error('Could not read the selected image.'));
        reader.readAsDataURL(file);
    });
    if (typeof imageData !== 'string') {
        throw new Error('Could not read the selected image.');
    }

    const result = await api('api/upload_profile_image.php', 'POST', { profile_image: imageData });
    const imagePath = result.profile_image || result.path;
    if (!result.success || !imagePath) {
        throw new Error(result.message || 'Profile picture upload failed.');
    }

    currentUser.profile_image = imagePath;
    sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
    renderUserAvatar();

    return imagePath;
}

async function refreshCurrentUser() {
    const profile = await api('api/get_current_member.php');
    if (
        !profile
        || profile.error
        || !['admin', 'member'].includes(profile.role)
        || !profile.username
    ) {
        throw new Error(profile && profile.error ? profile.error : 'Could not verify the signed-in account.');
    }

    currentUser = {
        role: profile.role,
        memberId: profile.member_id,
        username: profile.username,
        firstName: profile.first_name || '',
        profile_image: profile.profile_image || null
    };
    sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
    renderUserAvatar();
}

function bindProfileImageUpload() {
    const avatar = document.getElementById('userAvatar');
    const input = document.getElementById('userAvatarUploadInput');
    if (!avatar || !input || avatar.dataset.uploadBound) return;

    avatar.dataset.uploadBound = 'true';
    avatar.addEventListener('click', () => input.click());
    avatar.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            input.click();
        }
    });
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;

        try {
            toast('Uploading profile picture...', 'info');
            await uploadCurrentProfileImage(file);
            toast('Profile picture updated!');
        } catch (error) {
            toast(error.message || 'Profile picture upload failed.', 'error');
        } finally {
            input.value = '';
        }
    });
}

async function showDashboard() {
    try {
        await refreshCurrentUser();
    } catch (error) {
        console.error('Could not verify the signed-in account:', error);
        currentUser = null;
        sessionStorage.removeItem('currentUser');
        document.getElementById('dashboardApp').style.display = 'none';
        const landing = document.getElementById('landingWrapper');
        if (landing) landing.style.display = 'block';
        toast('Your signed-in account could not be verified. Please sign in again.', 'error');
        return;
    }

    const landing = document.getElementById('landingWrapper');
    if (landing) landing.style.display = 'none';
    document.getElementById('authWrapper').style.display = 'none';
    document.getElementById('dashboardApp').style.display = 'flex';
    const isAdmin = currentUser.role === 'admin';
    generateNav(isAdmin);
    document.getElementById('userNameDisplay').textContent = currentUser.username;
    document.getElementById('roleBadge').textContent = isAdmin ? 'Administrator' : 'Member';
    renderUserAvatar();
    bindProfileImageUpload();
    document.getElementById('greetingText').textContent = getGreeting() + ', ' + (currentUser.firstName || currentUser.username);
    await switchPage(isAdmin ? 'adminDashboard' : 'memberDashboard');
}

// ============= PAGE ROUTER =============
const titles = { adminDashboard: 'Dashboard', adminPayments: 'Payment Tracking & Collections', membersMgmt: 'Member Management', serviceRequestsMgmt: 'Service Requests', adminMap: 'Map & Location', policiesAdmin: 'Policies', reportsAdmin: 'Reports', auditLog: 'Security Logbook', memberDashboard: 'My Dashboard', memberProfile: 'My Profile', memberPayments: 'My Payment Tracking Book & Ledger', memberServices: 'Request Service', memberPolicies: 'Policies' };
async function switchPage(page) {
    document.getElementById('pageTitle').textContent = titles[page] || 'Dashboard';
    document.getElementById('pageContent').innerHTML = '<div class="loading-state"><div class="spinner"></div><p>Loading...</p></div>';
    setActiveNav(page);
    try {
        const renderers = { adminDashboard: renderAdminDashboard, adminPayments: renderAdminPayments, membersMgmt: renderMembersMgmt, serviceRequestsMgmt: renderServiceRequests, adminMap: renderAdminMap, policiesAdmin: renderAdminPolicies, reportsAdmin: renderAdminReports, auditLog: renderAuditLog, memberDashboard: renderMemberDashboard, memberProfile: renderMemberProfile, memberPayments: renderMemberPayments, memberServices: renderMemberServices, memberPolicies: renderMemberPolicies };
        if (renderers[page]) await renderers[page]();
        // Animate page content in
        const pc = document.getElementById('pageContent');
        pc.classList.remove('page-fade-in');
        void pc.offsetWidth;
        pc.classList.add('page-fade-in');
    } catch (e) { document.getElementById('pageContent').innerHTML = '<div class="empty-state"><div class="empty-icon">⚠️</div><p>Error loading page. Please try again.</p></div>'; console.error(e); }
}

// ============= ADMIN: DASHBOARD =============
async function renderAdminDashboard() {
    const stats = await api('api/get_dashboard_stats.php');
    const members = await api('api/get_members.php');
    const pending = members.filter(m => m.status === 'pending');
    let html = `<div class="dashboard-logo-header"><img src="assets/officelogo.png" alt="MemorialLife Logo" class="dashboard-logo-circle"><h2 class="dashboard-logo-title">MEMORIAL INFORMATION SYSTEM</h2><p class="dashboard-logo-subtitle">Administrator Dashboard</p></div>
    <div class="cards-grid">
        <div class="stat-card card-total"><div class="card-icon">👥</div><div class="card-value">${stats.total}</div><div class="card-label">Total Members</div></div>
        <div class="stat-card card-active"><div class="card-icon">✅</div><div class="card-value">${stats.active}</div><div class="card-label">Active Members</div></div>
        <div class="stat-card card-pending"><div class="card-icon">⏳</div><div class="card-value">${stats.pending}</div><div class="card-label">Pending Approval</div></div>
        <div class="stat-card card-eligible"><div class="card-icon">🏆</div><div class="card-value">${stats.eligible}</div><div class="card-label">Eligible (1yr+)</div></div>
    </div>`;
    if (pending.length > 0) {
        html += `<div class="table-card"><div class="table-header" style="display:flex; justify-content:space-between; align-items:center;"><h3>⏳ Pending Activations</h3><input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:200px;"></div><div class="table-scroll"><table><thead><tr><th>Member ID</th><th>Name</th><th>Contact</th><th>Status</th><th>Action</th></tr></thead><tbody>`;
        pending.forEach(m => {
            html += `<tr><td>${m.member_id}</td><td>${m.first_name} ${m.last_name}</td><td>${m.masked_contact || m.contact || '—'}</td><td><span class="badge badge-pending">Pending</span></td><td><button class="btn btn-primary btn-xs" onclick="viewMemberDetails(${m.id})">🔎 Check qualification</button> <button class="btn btn-success btn-xs" onclick="doUpdateStatus(${m.id},'active')">✅ Accept</button> <button class="btn btn-danger btn-xs" onclick="doUpdateStatus(${m.id},'declined')">❌ Decline</button></td></tr>`;
        });
        html += `</tbody></table></div></div>`;
    } else {
        html += `<div class="table-card"><div class="table-header"><h3>⏳ Pending Activations</h3></div><div class="empty-state"><div class="empty-icon">🎉</div><p>No pending activations!</p></div></div>`;
    }

    // Services section
    html += `
    <div class="benefits-section" style="margin-top:24px;">
        <h3>🎁 Memorial Package Inclusions — Worth ₱45,000</h3>
        <div style="background:linear-gradient(135deg, #e8f4fc, #d6eaf8);border-radius:14px;padding:18px 22px;margin-bottom:20px;display:flex;align-items:center;gap:14px;border:1px solid rgba(41,128,185,0.2);">
            <div style="font-size:2.2rem;">ℹ️</div>
            <div>
                <div style="font-weight:700;font-size:0.95rem;color:#1a5276;">Contestability Period: 1 Year</div>
                <div style="font-size:0.82rem;color:#2471a3;margin-top:2px;">Principal Member and other family members are eligible for this complete memorial package after 1 year of active membership. Currently <strong>${stats.eligible}</strong> member(s) are eligible.</div>
            </div>
        </div>
        <div class="benefits-grid">
            ${renderServiceCards('unlocked')}
        </div>
    </div>`;

    document.getElementById('pageContent').innerHTML = html;
}

// ============= ADMIN: MEMBERS MGMT =============
async function renderMembersMgmt() {
    const members = await api('api/get_members.php');
    let html = `<div class="table-card"><div class="table-header" style="display:flex; justify-content:space-between; align-items:center;"><h3>👥 All Members (${members.length})</h3><input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:200px;"></div><div class="table-scroll"><table><thead><tr><th>ID</th><th>Name</th><th>Contact</th><th>Date</th><th>Eligible</th><th>Status</th><th>Actions</th></tr></thead><tbody>`;
    if (members.length === 0) html += '<tr><td colspan="7" style="text-align:center;padding:30px;">No members yet</td></tr>';
    members.forEach(m => {
        const elig = new Date(m.contestability_end) <= new Date() ? '✅' : '⏳';
        const badgeCls = m.status === 'active' ? 'badge-active' : m.status === 'pending' ? 'badge-pending' : 'badge-inactive';
        
        let actionsHtml = `<button class="btn btn-primary btn-xs" onclick="viewMemberDetails(${m.id})">View</button>`;
        if (m.status === 'pending') {
            actionsHtml += `<button class="btn btn-success btn-xs" onclick="doUpdateStatus(${m.id},'active')">✅ Accept</button><button class="btn btn-danger btn-xs" onclick="doUpdateStatus(${m.id},'declined')">❌ Decline</button>`;
        }
        actionsHtml += `<button class="btn btn-outline btn-xs" onclick="doDelete(${m.id})">Delete</button>`;

        html += `<tr><td>${m.member_id}</td><td><strong>${m.first_name} ${m.last_name}</strong></td><td>${m.masked_contact || m.contact || '—'}</td><td>${m.membership_date || 'N/A'}</td><td>${elig}</td><td><span class="badge ${badgeCls}">${m.status}</span></td>
        <td><div class="actions-cell">${actionsHtml}</div></td></tr>`;
    });
    html += '</tbody></table></div></div>';
    document.getElementById('pageContent').innerHTML = html;
}

window.showEditProfileModal = async function(targetUserId = null) {
    let m;
    if (targetUserId) {
        m = await api('api/get_member_details.php?id=' + targetUserId);
    } else {
        m = await api('api/get_current_member.php');
    }
    if (!m || m.error) { toast('Could not load profile details', 'error'); return; }

    let bHtml = '';
    const bens = m.beneficiaries || [];
    for (let i = 0; i < 5; i++) {
        const b = bens[i] || {};
        bHtml += `
        <div style="border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:10px;background:#f8fafc;">
            <strong style="display:block;margin-bottom:8px;font-size:0.85rem;color:#334155;">Beneficiary #${i+1}</strong>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
                <input type="text" id="editBFirst_${i}" placeholder="First Name" value="${b.first_name || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
                <input type="text" id="editBMiddle_${i}" placeholder="Middle Name" value="${b.middle_name || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
                <input type="text" id="editBLast_${i}" placeholder="Last Name" value="${b.last_name || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-top:6px;">
                <input type="date" id="editBDob_${i}" value="${b.date_of_birth || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
                <input type="text" id="editBRel_${i}" placeholder="Relation" value="${b.relation || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
                <input type="text" id="editBPhone_${i}" placeholder="Contact No" value="${b.cellphone || ''}" style="padding:6px;border:1px solid #cbd5e1;border-radius:6px;font-size:0.85rem;">
            </div>
        </div>`;
    }

    const modal = document.createElement('div');
    modal.className = 'modal-overlay';
    modal.innerHTML = `
    <div class="modal-box" style="max-width:750px; width:95%; max-height:90vh; overflow-y:auto; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid var(--border); padding-bottom:12px;">
            <h3 style="margin:0;">✏️ Edit Information: ${m.first_name} ${m.last_name}</h3>
            <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">✕</button>
        </div>
        <form id="editProfileForm">
            <h4 style="margin:12px 0 8px; color:var(--primary);">Personal Details</h4>
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:10px;">
                <div><label style="font-size:0.8rem;font-weight:600;">First Name</label><input type="text" id="editFirstName" value="${m.first_name || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;" required></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Middle Name</label><input type="text" id="editMiddleName" value="${m.middle_name || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Last Name</label><input type="text" id="editLastName" value="${m.last_name || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;" required></div>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:10px; margin-top:10px;">
                <div><label style="font-size:0.8rem;font-weight:600;">Nickname</label><input type="text" id="editNickname" value="${m.nickname || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Sex</label><select id="editSex" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"><option value="Male" ${m.sex==='Male'?'selected':''}>Male</option><option value="Female" ${m.sex==='Female'?'selected':''}>Female</option></select></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Civil Status</label><select id="editCivilStatus" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"><option value="Single" ${m.civil_status==='Single'?'selected':''}>Single</option><option value="Married" ${m.civil_status==='Married'?'selected':''}>Married</option><option value="Widowed" ${m.civil_status==='Widowed'?'selected':''}>Widowed</option></select></div>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:10px; margin-top:10px;">
                <div><label style="font-size:0.8rem;font-weight:600;">Date of Birth</label><input type="date" id="editDob" value="${m.date_of_birth || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Cellphone</label><input type="text" id="editCellphone" value="${m.cellphone || m.contact || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Gmail</label><input type="email" id="editGmail" value="${m.gmail || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-top:10px;">
                <div><label style="font-size:0.8rem;font-weight:600;">Religion</label><input type="text" id="editReligion" value="${m.religion || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Occupation</label><input type="text" id="editOccupation" value="${m.occupation || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
            </div>

            <h4 style="margin:16px 0 8px; color:var(--primary);">Residence Address</h4>
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap:8px;">
                <div><label style="font-size:0.8rem;font-weight:600;">Purok</label><input type="text" id="editResPurok" value="${m.residence_purok || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Barangay</label><input type="text" id="editResBarangay" value="${m.residence_barangay || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">City / Municipality</label><input type="text" id="editResMun" value="${m.residence_mun_city || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
                <div><label style="font-size:0.8rem;font-weight:600;">Province</label><input type="text" id="editResProvince" value="${m.residence_province || ''}" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:6px;"></div>
            </div>

            <h4 style="margin:16px 0 8px; color:var(--primary);">Beneficiaries (Up to 5)</h4>
            ${bHtml}

            <div style="margin-top:20px; display:flex; justify-content:flex-end; gap:10px;">
                <button type="button" class="btn btn-outline" onclick="this.closest('.modal-overlay').remove()">Cancel</button>
                <button type="submit" class="btn btn-primary">💾 Save Information</button>
            </div>
        </form>
    </div>`;

    document.body.appendChild(modal);

    document.getElementById('editProfileForm').onsubmit = async (e) => {
        e.preventDefault();
        const beneficiaries = [];
        for (let i = 0; i < 5; i++) {
            const fname = document.getElementById(`editBFirst_${i}`).value.trim();
            const lname = document.getElementById(`editBLast_${i}`).value.trim();
            if (fname || lname) {
                beneficiaries.push({
                    first_name: fname,
                    middle_name: document.getElementById(`editBMiddle_${i}`).value.trim(),
                    last_name: lname,
                    date_of_birth: document.getElementById(`editBDob_${i}`).value,
                    relation: document.getElementById(`editBRel_${i}`).value.trim(),
                    cellphone: document.getElementById(`editBPhone_${i}`).value.trim()
                });
            }
        }

        const payload = {
            memberId: targetUserId || m.id,
            first_name: document.getElementById('editFirstName').value.trim(),
            middle_name: document.getElementById('editMiddleName').value.trim(),
            last_name: document.getElementById('editLastName').value.trim(),
            nickname: document.getElementById('editNickname').value.trim(),
            sex: document.getElementById('editSex').value,
            civil_status: document.getElementById('editCivilStatus').value,
            date_of_birth: document.getElementById('editDob').value,
            cellphone: document.getElementById('editCellphone').value.trim(),
            contact: document.getElementById('editCellphone').value.trim(),
            gmail: document.getElementById('editGmail').value.trim(),
            religion: document.getElementById('editReligion').value.trim(),
            occupation: document.getElementById('editOccupation').value.trim(),
            residence_purok: document.getElementById('editResPurok').value.trim(),
            residence_barangay: document.getElementById('editResBarangay').value.trim(),
            residence_mun_city: document.getElementById('editResMun').value.trim(),
            residence_province: document.getElementById('editResProvince').value.trim(),
            beneficiaries: beneficiaries
        };

        const res = await api('api/update_member_profile.php', 'POST', payload);
        if (res.success) {
            toast(res.message || 'Information updated successfully!');
            modal.remove();
            if (targetUserId && currentUser.role === 'admin') {
                renderMembersMgmt();
            } else {
                renderMemberProfile();
            }
        } else {
            toast(res.message || 'Failed to update info', 'error');
        }
    };
};

window.openImageZoom = function(src, title = 'Document Preview') {
    const modal = document.getElementById('imageZoomModal');
    const img = document.getElementById('zoomedImageElem');
    const t = document.getElementById('zoomModalTitle');
    if (modal && img) {
        img.src = src;
        if (t) t.textContent = title;
        modal.style.display = 'flex';
    } else {
        window.open(src, '_blank');
    }
};
window.closeImageZoomDirect = function() {
    const modal = document.getElementById('imageZoomModal');
    if (modal) modal.style.display = 'none';
};
window.closeImageZoom = function(e) {
    if (e.target && (e.target.id === 'imageZoomModal' || e.target.classList.contains('modal-overlay'))) {
        closeImageZoomDirect();
    }
};

window.viewMemberDetails = async function(id) {
    try {
        const m = await api('api/get_member_details.php?id=' + id);
        if (m.error) { toast('Error loading details', 'error'); return; }
        
        let bRows = '';
        if (m.beneficiaries && m.beneficiaries.length > 0) {
            m.beneficiaries.forEach((b, i) => {
                const age = b.date_of_birth ? Math.floor((Date.now() - new Date(b.date_of_birth).getTime()) / 31557600000) : '—';
                const ageBadge = typeof age === 'number' && age >= 18 ? '<span style="background:#e8f5ed;color:#16a34a;font-size:0.75rem;padding:2px 8px;border-radius:10px;font-weight:700;">Adult (18+)</span>' : (typeof age === 'number' ? '<span style="background:#fefce8;color:#d97706;font-size:0.75rem;padding:2px 8px;border-radius:10px;font-weight:700;">Minor</span>' : '');
                bRows += `<tr>
                    <td>${i+1}</td>
                    <td><strong>${b.first_name} ${b.middle_name ? b.middle_name + ' ' : ''}${b.last_name}</strong></td>
                    <td>${b.relation || '—'}</td>
                    <td>${b.masked_date_of_birth || '—'}</td>
                    <td>${age} ${ageBadge}</td>
                    <td>${b.civil_status || '—'}</td>
                    <td>${b.masked_cellphone || '—'}</td>
                </tr>`;
            });
        } else {
            bRows = `<tr><td colspan="7" style="text-align:center;padding:20px;color:#999;">No beneficiaries registered</td></tr>`;
        }

        const isPending = (m.status === 'pending');
        const statusBadge = m.status === 'active' 
            ? '<span class="badge badge-active" style="font-size:0.85rem;padding:6px 14px;">ACTIVE MEMBER</span>'
            : (m.status === 'declined' 
                ? '<span class="badge badge-danger" style="font-size:0.85rem;padding:6px 14px;">DECLINED</span>'
                : '<span class="badge badge-pending" style="font-size:0.85rem;padding:6px 14px;">PENDING APPLICATION</span>');

        const validIdPreview = m.valid_id_image_url 
            ? `<div class="doc-preview-box">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <strong style="font-size:0.88rem;color:#1a2e22;">🪪 Valid Government ID (${m.valid_id_type || 'ID'})</strong>
                    <span class="security-badge-validated" style="color:#16a34a;font-size:0.75rem;font-weight:700;">🔒 Private Gateway</span>
                </div>
                <div style="position:relative;border-radius:8px;overflow:hidden;background:#eee;margin-bottom:10px;">
                    <img src="${m.valid_id_image_url}" alt="Government ID" class="doc-preview-img" style="width:100%;height:180px;object-fit:cover;cursor:pointer;" onclick="openImageZoom('${m.valid_id_image_url}', 'Government ID: ${m.first_name} ${m.last_name}')">
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-size:0.8rem;color:#666;">ID No: <strong>${m.masked_valid_id_no || '—'}</strong></span>
                    <button type="button" class="btn btn-outline btn-xs" onclick="openImageZoom('${m.valid_id_image_url}', 'Government ID: ${m.first_name} ${m.last_name}')">🔍 Inspect / Zoom</button>
                </div>
               </div>`
            : `<div class="doc-preview-box" style="text-align:center;padding:30px;color:#999;">No valid ID image uploaded</div>`;

        const residencePreview = m.residence_image_url 
            ? `<div class="doc-preview-box">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <strong style="font-size:0.88rem;color:#1a2e22;">🏠 Proof of Residence</strong>
                    <span class="security-badge-validated" style="color:#16a34a;font-size:0.75rem;font-weight:700;">🔒 Private Gateway</span>
                </div>
                <div style="position:relative;border-radius:8px;overflow:hidden;background:#eee;margin-bottom:10px;">
                    <img src="${m.residence_image_url}" alt="Residence Proof" class="doc-preview-img" style="width:100%;height:180px;object-fit:cover;cursor:pointer;" onclick="openImageZoom('${m.residence_image_url}', 'Proof of Residence: ${m.first_name} ${m.last_name}')">
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-size:0.8rem;color:#666;">Barangay / Proof Document</span>
                    <button type="button" class="btn btn-outline btn-xs" onclick="openImageZoom('${m.residence_image_url}', 'Proof of Residence: ${m.first_name} ${m.last_name}')">🔍 Inspect / Zoom</button>
                </div>
               </div>`
            : `<div class="doc-preview-box" style="text-align:center;padding:30px;color:#999;">No residence proof uploaded</div>`;

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `<div class="modal-box" style="max-width:960px; width:95%; max-height:92vh; overflow-y:auto; padding:26px;">
            <!-- Review Console Header -->
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid var(--border); padding-bottom:14px; flex-wrap:wrap; gap:10px;">
                <div style="display:flex; align-items:center; gap:12px;">
                    <h3 style="margin:0; font-size:1.3rem;">📋 Member Review Console: ${m.first_name} ${m.last_name}</h3>
                    ${statusBadge}
                </div>
                <div style="display:flex; gap:8px;">
                    ${isPending ? `
                        <button class="btn btn-success btn-sm" onclick="this.closest('.modal-overlay').remove(); doUpdateStatus(${m.id}, 'active')">✅ Accept Application</button>
                        <button class="btn btn-danger btn-sm" onclick="this.closest('.modal-overlay').remove(); doUpdateStatus(${m.id}, 'declined')">❌ Decline Application</button>
                    ` : ''}
                    <button class="btn btn-primary btn-sm" onclick="this.closest('.modal-overlay').remove(); showEditProfileModal(${m.id})">✏️ Edit Member Info</button>
                    <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">✕ Close</button>
                </div>
            </div>

            <!-- Unified 2-Column Review Layout -->
            <div class="review-console-layout" style="display:grid; grid-template-columns:1.15fr 0.85fr; gap:20px; margin-bottom:20px;">
                <!-- Column 1: Member Data & Address -->
                <div>
                    <div class="info-card" style="margin-bottom:16px;">
                        <div class="card-header-with-icon"><span class="card-icon">👤</span><h4>Personal & Account Information</h4></div>
                        <div class="info-list">
                            <div class="info-item"><span class="label">Full Name</span><span class="value"><strong>${m.first_name} ${m.middle_name ? m.middle_name + ' ' : ''}${m.last_name}</strong></span></div>
                            <div class="info-item"><span class="label">Nickname</span><span class="value">${m.nickname || '—'}</span></div>
                            <div class="info-item"><span class="label">Member ID</span><span class="value"><code>${m.member_id}</code></span></div>
                            <div class="info-item"><span class="label">Sex / Civil Status</span><span class="value">${m.sex || '—'} / ${m.civil_status || '—'}</span></div>
                            <div class="info-item"><span class="label">Date of Birth</span><span class="value">${m.masked_date_of_birth || '—'}</span></div>
                            <div class="info-item"><span class="label">Cellphone Contact</span><span class="value"><strong>${m.masked_cellphone || m.masked_contact || '—'}</strong></span></div>
                            <div class="info-item"><span class="label">Gmail / Username</span><span class="value">${m.username || '—'}</span></div>
                            <div class="info-item"><span class="label">Religion / Occupation</span><span class="value">${m.religion || '—'} / ${m.occupation || '—'}</span></div>
                        </div>
                    </div>

                    <div class="info-card" style="margin-bottom:16px;">
                        <div class="card-header-with-icon"><span class="card-icon">🏠</span><h4>Address & Collection</h4></div>
                        <div class="info-list">
                            <div class="info-item"><span class="label">Residence Address</span><span class="value">${[m.residence_purok, m.residence_barangay, m.residence_mun_city, m.residence_province].filter(Boolean).join(', ') || '—'}</span></div>
                            <div class="info-item"><span class="label">Place of Birth</span><span class="value">${[m.birth_place_purok, m.birth_place_barangay, m.birth_place_mun_city, m.birth_place_province].filter(Boolean).join(', ') || '—'}</span></div>
                            <div class="info-item"><span class="label">Collection Address</span><span class="value">${m.collection_address || '—'}</span></div>
                            <div class="info-item"><span class="label">Payor Name</span><span class="value">${m.payor_name || '—'}</span></div>
                        </div>
                    </div>

                    <div class="info-card">
                        <div class="card-header-with-icon"><span class="card-icon">📅</span><h4>Plan Details & Timeline</h4></div>
                        <div class="info-list">
                            <div class="info-item"><span class="label">Membership Date</span><span class="value">${m.membership_date || '—'}</span></div>
                            <div class="info-item"><span class="label">Insurance Avail Date</span><span class="value">${m.insurance_avail_date || '—'}</span></div>
                            <div class="info-item"><span class="label">Contestability End</span><span class="value">${m.contestability_end || '—'}</span></div>
                            <div class="info-item"><span class="label">Package</span><span class="value">${m.membership_type || 'Regular'}</span></div>
                        </div>
                    </div>
                </div>

                <!-- Column 2: Uploaded ID & Residence Documents Review Gallery -->
                <div>
                    <div style="background:#ffffff; border:1px solid var(--border); border-radius:12px; padding:18px;">
                        <h4 style="margin:0 0 14px 0; display:flex; align-items:center; gap:8px;">
                            <span>🖼️</span> Identity Documents Verification
                        </h4>
                        ${validIdPreview}
                        ${residencePreview}
                    </div>
                </div>
            </div>

            <!-- Beneficiaries Table -->
            <div class="table-card">
                <div class="table-header"><h3>👥 Family Members / Beneficiaries (${m.beneficiaries ? m.beneficiaries.length : 0})</h3></div>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr><th>#</th><th>Name</th><th>Relation</th><th>Birth Date</th><th>Age</th><th>Civil Status</th><th>Contact</th></tr>
                        </thead>
                        <tbody>${bRows}</tbody>
                    </table>
                </div>
            </div>

            <div style="margin-top:20px; display:flex; justify-content:space-between; align-items:center;">
                <div>
                    ${isPending ? `<span style="font-size:0.85rem;color:#d97706;font-weight:600;">⚠️ Application is pending review. Review the uploaded ID documents and accept or decline.</span>` : ''}
                </div>
                <div style="display:flex; gap:10px;">
                    ${isPending ? `
                        <button class="btn btn-success" onclick="this.closest('.modal-overlay').remove(); doUpdateStatus(${m.id}, 'active')">✅ Accept Application</button>
                        <button class="btn btn-danger" onclick="this.closest('.modal-overlay').remove(); doUpdateStatus(${m.id}, 'declined')">❌ Decline Application</button>
                    ` : ''}
                    <button class="btn btn-outline" onclick="this.closest('.modal-overlay').remove()">Close</button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(overlay);
    } catch (e) {
        toast('Failed to load member details', 'error');
        console.error(e);
    }
};
window.doUpdateStatus = async (id, status) => { const res = await api('api/update_member_status.php', 'POST', { memberId: id, status }); if (res.success) { toast('Registration ' + status); switchPage(document.querySelector('#dynamicNav a.active')?.dataset.page || 'adminDashboard'); } else { toast(res.message || 'Decision failed', 'error'); } };
window.doDelete = async (id) => { if (!confirm('Permanently delete this member?')) return; await api('api/delete_member.php', 'POST', { memberId: id }); toast('Member deleted', 'info'); renderMembersMgmt(); };

// ============= ADMIN: SECURITY LOGBOOK WITH CHANGE SNAPSHOTS =============
async function renderAuditLog() {
    const logs = await api('api/get_audit_logs.php');
    window.currentAuditLogs = Array.isArray(logs) ? logs : [];

    let html = `<div class="table-card">
        <div class="table-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 style="margin:0;">🛡️ Security Audit Logbook (${window.currentAuditLogs.length})</h3>
                <p style="font-size:0.82rem;color:var(--text-secondary);margin:4px 0 0 0;">Deleting a log requires a reason and creates a permanent deletion record.</p>
            </div>
            <button class="btn btn-outline btn-sm" onclick="viewAuditDeletionHistory()">Deletion history</button>
            <input type="text" placeholder="Search logbook..." onkeyup="filterTable(this)" style="padding:6px 12px;border:1px solid var(--border);border-radius:6px;font-size:0.9rem;min-width:200px;">
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Date and Time</th>
                        <th>Event</th>
                        <th>Sensitivity</th>
                        <th>User</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Change Diff</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>`;

    if (window.currentAuditLogs.length === 0) {
        html += '<tr><td colspan="8" style="text-align:center;padding:30px;">No security events recorded yet.</td></tr>';
    } else {
        window.currentAuditLogs.forEach((log, idx) => {
            const isHigh = log.sensitivity_level === 'high';
            const sensBadge = isHigh 
                ? '<span style="background:#fee2e2;color:#dc2626;font-size:0.72rem;font-weight:800;padding:2px 8px;border-radius:12px;letter-spacing:0.5px;">HIGH-RISK</span>'
                : '<span style="background:#f1f5f9;color:#64748b;font-size:0.72rem;font-weight:600;padding:2px 8px;border-radius:12px;">Standard</span>';

            const hasDiff = log.old_values || log.new_values;
            const diffBtn = hasDiff
                ? `<button class="btn btn-outline btn-xs" onclick="viewAuditDiff(${idx})" style="font-size:0.75rem;padding:2px 8px;">🔍 View Diff</button>`
                : '<span style="color:#94a3b8;font-size:0.75rem;">—</span>';

            html += `<tr>
                <td style="font-size:0.82rem;white-space:nowrap;">${log.created_at}</td>
                <td><span class="badge" style="font-size:0.75rem;">${log.event_type}</span></td>
                <td>${sensBadge}</td>
                <td style="font-weight:600;">${log.actor_username || 'System'}</td>
                <td style="font-size:0.85rem;">${log.description}</td>
                <td><code style="font-size:0.78rem;">${log.ip_address || '—'}</code></td>
                <td>${diffBtn}</td>
                <td><button class="btn btn-danger btn-xs" onclick="deleteAuditLog(${Number(log.id)})">Delete</button></td>
            </tr>`;
        });
    }
    html += '</tbody></table></div></div>';
    document.getElementById('pageContent').innerHTML = html;
}

window.viewAuditDiff = function(idx) {
    const log = window.currentAuditLogs?.[idx];
    if (!log) return;

    let oldJson = 'None';
    let newJson = 'None';
    try {
        if (log.old_values) oldJson = JSON.stringify(typeof log.old_values === 'string' ? JSON.parse(log.old_values) : log.old_values, null, 2);
    } catch (_) { oldJson = log.old_values; }

    try {
        if (log.new_values) newJson = JSON.stringify(typeof log.new_values === 'string' ? JSON.parse(log.new_values) : log.new_values, null, 2);
    } catch (_) { newJson = log.new_values; }

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal-box" style="max-width:700px; width:95%; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid var(--border); padding-bottom:12px;">
            <h3 style="margin:0;">🔍 Audit Log Change Snapshot</h3>
            <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">✕ Close</button>
        </div>
        <p style="font-size:0.85rem; color:#666; margin-bottom:14px;">
            Event: <strong>${log.event_type}</strong> | Actor: <strong>${log.actor_username || 'System'}</strong> | Time: <strong>${log.created_at}</strong>
        </p>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:20px;">
            <div>
                <h5 style="color:#dc2626; margin:0 0 6px 0;">🔴 Previous Values (Old)</h5>
                <pre style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px; font-size:0.78rem; max-height:260px; overflow:auto; font-family:monospace;">${oldJson}</pre>
            </div>
            <div>
                <h5 style="color:#16a34a; margin:0 0 6px 0;">🟢 Updated Values (New)</h5>
                <pre style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:10px; font-size:0.78rem; max-height:260px; overflow:auto; font-family:monospace;">${newJson}</pre>
            </div>
        </div>
        <div style="text-align:right;">
            <button class="btn btn-primary btn-sm" onclick="this.closest('.modal-overlay').remove()">Close</button>
        </div>
    </div>`;
    document.body.appendChild(overlay);
};

window.deleteAuditLog = async function(id) {
    const reason = prompt('Enter the reason for deleting this audit log. This reason will be retained permanently.');
    if (reason === null) return;

    if (!reason.trim()) {
        toast('A reason is required.', 'error');
        return;
    }

    if (!confirm(`Delete audit log #${id}? A permanent deletion record will remain.`)) return;

    const result = await api('api/delete_audit_log.php', 'POST', {
        auditLogId: id,
        reason: reason.trim(),
    });

    if (!result.success) {
        toast(result.message || result.error || 'Audit log deletion failed.', 'error');
        return;
    }

    toast(result.message, 'success');
    await renderAuditLog();
};

window.viewAuditDeletionHistory = async function() {
    const records = await api('api/get_audit_log_deletions.php');
    if (!Array.isArray(records)) {
        toast(records.message || records.error || 'Unable to load deletion history.', 'error');
        return;
    }

    const rows = records.length
        ? records.map(record => `<tr>
            <td>${escapeHtml(record.audit_log_id)}</td>
            <td>${escapeHtml(record.target_event_type)}</td>
            <td>${escapeHtml(record.target_actor_username || 'System')}</td>
            <td>${escapeHtml(record.deleted_by_username)}</td>
            <td>${escapeHtml(record.reason)}</td>
            <td>${escapeHtml(record.deleted_at)}</td>
        </tr>`).join('')
        : '<tr><td colspan="6" style="text-align:center;padding:24px;">No deletion records found.</td></tr>';

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal-box" style="max-width:1000px;width:95%;padding:24px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;border-bottom:1px solid var(--border);padding-bottom:12px;">
            <h3 style="margin:0;">Permanent Audit Log Deletion History</h3>
            <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">✕ Close</button>
        </div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Deleted Log ID</th><th>Event</th><th>Original Actor</th><th>Deleted By</th><th>Reason</th><th>Deleted At</th></tr></thead>
                <tbody>${rows}</tbody>
            </table>
        </div>
    </div>`;
    document.body.appendChild(overlay);
};

// ============= ADMIN: SERVICE REQUESTS =============
async function renderServiceRequests() {
    const reqs = await api('api/get_requests.php');
    let html = `<div class="table-card"><div class="table-header" style="display:flex; justify-content:space-between; align-items:center;"><h3>📋 Service Requests (${reqs.length})</h3><input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:200px;"></div><div class="table-scroll"><table><thead><tr><th>Request ID</th><th>Member</th><th>Service</th><th>Date</th><th>Death Certificate</th><th>Status</th><th>Update</th></tr></thead><tbody>`;
    if (reqs.length === 0) html += '<tr><td colspan="7" style="text-align:center;padding:30px;">No requests yet</td></tr>';
    reqs.forEach(r => {
        const badgeCls = r.status === 'approved' ? 'badge-approved' : r.status === 'completed' ? 'badge-completed' : 'badge-pending';
        const certCell = r.death_certificate_url
            ? `<a href="${r.death_certificate_url}" target="_blank" rel="noopener" style="color:var(--primary);font-weight:600;font-size:0.82rem;" onclick="event.stopPropagation(); showDeathCertModal('${r.death_certificate_url}'); return false;">📄 View</a>`
            : '<span style="color:#94a3b8;font-size:0.82rem;">Not uploaded</span>';
        html += `<tr><td><strong>${r.request_id}</strong></td><td>${r.member_name}</td><td>${r.service_type}</td><td>${r.request_date}</td><td>${certCell}</td><td><span class="badge ${badgeCls}">${r.status}</span></td>
        <td><select onchange="doUpdateRequest('${r.request_id}',this.value)" style="padding:6px 10px;border-radius:8px;border:1px solid #ddd;font-size:0.82rem;"><option value="pending" ${r.status === 'pending' ? 'selected' : ''}>Pending</option><option value="approved" ${r.status === 'approved' ? 'selected' : ''}>Approved</option><option value="completed" ${r.status === 'completed' ? 'selected' : ''}>Completed</option><option value="declined" ${r.status === 'declined' ? 'selected' : ''}>Declined</option></select></td></tr>`;
    });
    html += '</tbody></table></div></div>';
    document.getElementById('pageContent').innerHTML = html;
}
window.showDeathCertModal = function(imagePath) {
    const m = document.createElement('div');
    m.className = 'modal-overlay';
    m.innerHTML = `<div class="modal-box" style="max-width:700px;width:95%;padding:24px;text-align:center;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;border-bottom:1px solid var(--border);padding-bottom:12px;">
            <h3 style="margin:0;">📄 Death Certificate</h3>
            <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">✕ Close</button>
        </div>
        <img src="${imagePath}" style="max-width:100%;max-height:70vh;border-radius:10px;border:1px solid #e2e8f0;object-fit:contain;" alt="Death Certificate">
        <div style="margin-top:14px;"><a href="${imagePath}" target="_blank" rel="noopener" class="btn btn-outline btn-sm">⬇️ Open Full Size</a></div>
    </div>`;
    document.body.appendChild(m);
    m.addEventListener('click', (e) => { if (e.target === m) m.remove(); });
};
window.doUpdateRequest = async (id, status) => {
    const response = await api('api/update_request.php', 'POST', { requestId: id, status });
    if (!response.success) {
        toast(response.message || 'The request status was not updated.', 'error');
        await renderServiceRequests();
        return;
    }

    toast(response.message || 'Request status updated.');
    await renderServiceRequests();
};

// ============= ADMIN: MAP =============
async function renderAdminMap() {
    const office = await api('api/get_office.php');
    officeLocation = office;
    const images = await api('api/get_map_images.php');
    mapImages = images;
    let html = `<div class="map-container"><h3>📍 Office Location & Memorial Map</h3>
        <div class="coord-controls"><div class="form-group"><label>Latitude</label><input id="latInput" value="${office.lat}"></div><div class="form-group"><label>Longitude</label><input id="lngInput" value="${office.lng}"></div><button class="btn btn-outline btn-sm" id="applyCoordsBtn">Apply</button></div>
        <div class="search-row"><input id="addressSearch" placeholder="Search address..."><button class="btn btn-primary btn-sm" id="searchAddressBtn">🔍 Search</button></div>
        <div id="adminMap"></div>
        <button class="btn btn-primary" id="saveOfficeBtn">💾 Save Office Location</button>
        <div class="upload-section"><h4>➕ Add Memorial Picture</h4><p style="font-size:0.85rem;color:var(--text-secondary);margin:8px 0;">Click on the map to set coordinates: <strong id="clickCoordSpan">Not selected</strong></p>
        <div class="upload-grid"><input id="newImgTitle" placeholder="Title"><textarea id="newImgDesc" placeholder="Description" rows="1"></textarea></div>
        <div style="display:flex;gap:10px;align-items:center;margin-bottom:12px;"><input type="file" id="newImgFile" accept="image/*" style="flex:1;"><button class="btn btn-success btn-sm" id="uploadImageBtn">Upload</button></div>
        <div class="img-gallery" id="mapImagesGallery"></div></div></div>`;
    document.getElementById('pageContent').innerHTML = html;
    setTimeout(() => initAdminMap(office, images), 100);
}
function initAdminMap(office, images) {
    if (adminMapInstance) adminMapInstance.remove();
    adminMapInstance = L.map('adminMap').setView([office.lat, office.lng], 15);
    L.tileLayer(TILE, { attribution: ATTR }).addTo(adminMapInstance);
    officeMarker = L.marker([office.lat, office.lng], { draggable: true }).addTo(adminMapInstance);
    officeMarker.on('dragend', e => { const p = e.target.getLatLng(); document.getElementById('latInput').value = p.lat; document.getElementById('lngInput').value = p.lng; });
    adminMapInstance.on('click', e => { officeMarker.setLatLng(e.latlng); document.getElementById('latInput').value = e.latlng.lat; document.getElementById('lngInput').value = e.latlng.lng; document.getElementById('clickCoordSpan').textContent = e.latlng.lat.toFixed(5) + ', ' + e.latlng.lng.toFixed(5); window.lastClickedPos = e.latlng; });
    document.getElementById('applyCoordsBtn').onclick = () => { let lat = parseFloat(document.getElementById('latInput').value), lng = parseFloat(document.getElementById('lngInput').value); officeMarker.setLatLng([lat, lng]); adminMapInstance.setView([lat, lng]); };
    document.getElementById('searchAddressBtn').onclick = async () => { let q = document.getElementById('addressSearch').value; if (!q) return; let r = await fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&limit=1'); let d = await r.json(); if (d.length) { let lat = parseFloat(d[0].lat), lng = parseFloat(d[0].lon); officeMarker.setLatLng([lat, lng]); adminMapInstance.setView([lat, lng], 16); document.getElementById('latInput').value = lat; document.getElementById('lngInput').value = lng; toast('Location found!'); } else toast('Address not found', 'error'); };
    document.getElementById('saveOfficeBtn').onclick = async () => { let p = officeMarker.getLatLng(); await api('api/update_office.php', 'POST', { lat: p.lat, lng: p.lng }); toast('Office location saved!'); };
    images.forEach(img => { let m = L.marker([img.lat, img.lng]).addTo(adminMapInstance); m.bindPopup('<b>' + escapeHtml(img.title) + '</b><br><img src="' + escapeHtml(img.image_path) + '" width="120"><br>' + escapeHtml(img.description) + '<br><a href="#" onclick="event.preventDefault();doDeleteImage(' + img.id + ')">🗑️ Delete</a>'); });
    window.lastClickedPos = { lat: office.lat, lng: office.lng };
    document.getElementById('uploadImageBtn').onclick = async () => { let t = document.getElementById('newImgTitle').value, d = document.getElementById('newImgDesc').value, f = document.getElementById('newImgFile').files[0]; if (!t || !f) { toast('Title and image required', 'error'); return; } let fd = new FormData(); fd.append('title', t); fd.append('description', d); fd.append('lat', window.lastClickedPos.lat); fd.append('lng', window.lastClickedPos.lng); fd.append('image', f);     let r = await fetch('api/upload_map_image.php', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfTokenFromMeta() }, body: fd }); let res = await r.json(); if (res.success) { toast('Image uploaded!'); renderAdminMap(); } else toast('Upload failed', 'error'); };
    // Gallery
    const gal = document.getElementById('mapImagesGallery');
    if (gal) gal.innerHTML = images.map(i => `<div class="img-card"><img src="${escapeHtml(i.image_path)}"><div class="img-info"><div class="img-title">${escapeHtml(i.title)}</div><span class="img-delete" onclick="event.stopPropagation();doDeleteImage(${i.id})">🗑️ Delete</span></div></div>`).join('');
}
window.doDeleteImage = async (id) => { if (!confirm('Delete this image?')) return; await api('api/delete_map_image.php', 'POST', { id }); toast('Image deleted'); renderAdminMap(); };

// ============= ADMIN: POLICIES =============
async function renderAdminPolicies() {
    const d = await api('api/get_policies.php');
    document.getElementById('pageContent').innerHTML = `<div class="policy-card"><h3>📜 Edit Policies</h3><p style="font-size:0.85rem;color:var(--text-secondary);margin:8px 0 16px;">These policies are visible to all members.</p><textarea id="policyEditor" style="width:100%;min-height:300px;border-radius:12px;padding:16px;font-size:0.9rem;border:1.5px solid var(--border);">${d.policies || ''}</textarea><br><button class="btn btn-primary" style="margin-top:12px;" onclick="doSavePolicy()">💾 Save Policies</button></div>`;
}
window.doSavePolicy = async () => { await api('api/update_policies.php', 'POST', { policies: document.getElementById('policyEditor').value }); toast('Policies saved!'); };

// ============= ADMIN: REPORTS =============
async function renderAdminReports() {
    const stats = await api('api/get_dashboard_stats.php');
    const members = await api('api/get_members.php');
    let html = `<div class="cards-grid">
        <div class="stat-card card-active"><div class="card-icon">✅</div><div class="card-value">${stats.active}</div><div class="card-label">Active Members</div></div>
        <div class="stat-card card-eligible"><div class="card-icon">🏆</div><div class="card-value">${stats.eligible}</div><div class="card-label">Eligible Members</div></div>
        <div class="stat-card card-pending"><div class="card-icon">📋</div><div class="card-value">${stats.pending}</div><div class="card-label">Pending Requests</div></div>
    </div><div class="table-card"><div class="table-header" style="display:flex; justify-content:space-between; align-items:center;"><h3>📊 Eligibility Report</h3><input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:200px;"></div><div class="table-scroll"><table><thead><tr><th>Name</th><th>Member ID</th><th>Membership Date</th><th>Contestability End</th><th>Eligible</th></tr></thead><tbody>`;
    members.forEach(m => {
        const e = m.status === 'active' && Boolean(m.contestability_end) && new Date(m.contestability_end) <= new Date();
        html += `<tr><td><strong>${m.first_name} ${m.last_name}</strong></td><td>${m.member_id}</td><td>${m.membership_date || 'N/A'}</td><td>${m.contestability_end || 'N/A'}</td><td><span class="badge ${e ? 'badge-active' : 'badge-pending'}">${e ? 'Eligible' : 'Pending'}</span></td></tr>`;
    });
    html += '</tbody></table></div></div>';
    document.getElementById('pageContent').innerHTML = html;
}

// ============= MEMBER: DASHBOARD =============
async function renderMemberDashboard() {
    try {
        const me = await api('api/get_current_member.php');
        const reqs = await api('api/get_member_requests.php') || [];
        if (me.error) throw new Error(me.error);

        let elig = Boolean(me.eligible);
        const startDate = me.membership_date ? new Date(me.membership_date) : new Date();
        const endDate = me.contestability_end ? new Date(me.contestability_end) : new Date();
        const now = new Date();
        const validStart = !isNaN(startDate.getTime());
        const validEnd = !isNaN(endDate.getTime());
        const totalDays = (validStart && validEnd) ? Math.max(1, (endDate - startDate) / 86400000) : 365;
        const elapsedDays = validStart ? Math.min(totalDays, Math.max(0, (now - startDate) / 86400000)) : 0;
        const progressPct = Math.min(100, Math.round((elapsedDays / totalDays) * 100)) || 0;
        const daysLeft = validEnd ? Math.max(0, Math.ceil((endDate - now) / 86400000)) : 0;
        const memberSince = validStart ? startDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }) : 'N/A';
        const cardClass = elig ? 'unlocked' : 'locked';

        let html = `
        <div class="dashboard-logo-header">
            <img src="assets/officelogo.png" alt="MemorialLife Logo" class="dashboard-logo-circle">
            <h2 class="dashboard-logo-title">MEMORIAL INFORMATION SYSTEM</h2>
            <p class="dashboard-logo-subtitle">Official Member Portal</p>
        </div>
        <div class="welcome-banner">
            <div class="welcome-content">
                <h2>${getGreeting()}, ${me.first_name}!</h2>
                <p>Your memorial plan is ${me.status === 'active' ? 'fully protected' : 'pending activation'}.</p>
                <div class="banner-meta">
                    <span class="meta-item">🆔 ${me.member_id}</span>
                    <span class="meta-item">📅 Joined ${memberSince}</span>
                    <span class="meta-item">${me.status === 'active' ? '🟢 Active Member' : '🟡 ' + me.status}</span>
                </div>
            </div>
            <div class="welcome-visual">🏆</div>
        </div>
        <div class="member-stats">
            <div class="member-stat"><div class="stat-icon" style="background:var(--success-bg);">🛡️</div><div class="stat-text"><h4>Plan Status</h4><div class="stat-val" style="color:${me.status === 'active' ? 'var(--success)' : 'var(--warning)'}">${me.status === 'active' ? 'Active' : 'Pending'}</div></div></div>
            <div class="member-stat"><div class="stat-icon" style="background:var(--warning-bg);">⏳</div><div class="stat-text"><h4>Contestability</h4><div class="stat-val">${elig ? 'Complete ✅' : !me.contestability_end ? 'Date unavailable' : daysLeft + ' days'}</div></div></div>
            <div class="member-stat"><div class="stat-icon" style="background:${elig ? 'var(--success-bg)' : 'var(--danger-bg)'};">🎁</div><div class="stat-text"><h4>Benefits</h4><div class="stat-val" style="color:${elig ? 'var(--success)' : 'var(--danger)'}">${elig ? 'Unlocked' : 'Locked'}</div></div></div>
        </div>
        <div class="benefits-section">
            <div class="section-header"><h3>🎁 Memorial Package Inclusions</h3><span class="section-badge">₱45,000 Value</span></div>
            <div class="eligibility-alert" style="background:${elig ? 'linear-gradient(135deg, #e8f5ed, #d4edda)' : 'linear-gradient(135deg, #fef8e7, #fff3cd)'};">
                <div class="alert-icon">${elig ? '🎉' : '🔒'}</div>
                <div class="alert-text"><strong>${elig ? 'All Benefits Unlocked!' : 'Benefits Locked — Contestability In Progress'}</strong>
                <p>${elig ? 'You are now fully eligible for the complete memorial package listed below.' : me.status !== 'active' ? 'Your membership must be active before full benefits are available.' : !me.contestability_end ? 'Your contestability end date is not on file. Please contact the office.' : 'Complete your 1-year contestability period to unlock the full memorial package.'}</p></div>
            </div>
            <div class="benefits-grid">${renderServiceCards(cardClass, elig)}</div>
        </div>
        <!-- Real-Time Benefits Unlock Countdown Card -->
        <div class="countdown-card" id="benefitCountdownCard">
            <div class="countdown-header">
                <div class="countdown-title">
                    <span>⏱️ Full Benefits Unlock Timer</span>
                </div>
                <span class="countdown-badge-live">LIVE COUNTDOWN</span>
            </div>
            <div id="countdownTimerContainer">
                <div class="countdown-grid">
                    <div class="countdown-block">
                        <div class="countdown-num" id="cdDays">00</div>
                        <div class="countdown-unit">Days</div>
                    </div>
                    <div class="countdown-block">
                        <div class="countdown-num" id="cdHours">00</div>
                        <div class="countdown-unit">Hours</div>
                    </div>
                    <div class="countdown-block">
                        <div class="countdown-num" id="cdMinutes">00</div>
                        <div class="countdown-unit">Minutes</div>
                    </div>
                    <div class="countdown-block">
                        <div class="countdown-num" id="cdSeconds">00</div>
                        <div class="countdown-unit">Seconds</div>
                    </div>
                </div>
                <div class="progress-track" style="background:rgba(255,255,255,0.15); height:8px; border-radius:4px; margin-top:14px; overflow:hidden;">
                    <div class="progress-fill" id="cdProgressFill" style="background:#c9a84c; height:100%; width:${progressPct}%; transition:width 1s linear;"></div>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:#d1d5db; margin-top:8px;">
                    <span>Joined: ${me.membership_date || 'N/A'}</span>
                    <span id="cdPercentText">${progressPct}% Completed</span>
                    <span>Maturity Date: ${me.contestability_end || 'N/A'}</span>
                </div>
            </div>
        </div>`;

        // Service Requests with 3-Step Stepper
        if (reqs.length > 0) {
            html += `<div class="table-card" style="margin-top:24px;">
                <div class="table-header" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3>📋 My Service Requests (${reqs.length})</h3>
                    <input type="text" placeholder="Filter requests..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.85rem; min-width:160px;">
                </div>
                <div style="padding:16px;">`;
            
            reqs.forEach(r => {
                const isApproved = (r.status === 'approved' || r.status === 'completed');
                const isCompleted = (r.status === 'completed');
                const isDeclined = (r.status === 'declined');

                html += `
                <div style="background:#ffffff; border:1px solid var(--border); border-radius:12px; padding:18px 20px; margin-bottom:16px; box-shadow:0 2px 6px rgba(0,0,0,0.02);">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:14px; border-bottom:1px solid #f1f5f9; padding-bottom:10px;">
                        <div>
                            <span style="font-weight:700; font-size:1.05rem; color:#1a2e22;">${r.service_type}</span>
                            <span style="font-size:0.8rem; color:#64748b; margin-left:8px;">(Req ID: <code>${r.request_id}</code>)</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px;">
                            <span style="font-size:0.82rem; color:#64748b;">📅 ${r.request_date || 'N/A'}</span>
                            <span class="badge ${isCompleted ? 'badge-completed' : isApproved ? 'badge-approved' : isDeclined ? 'badge-danger' : 'badge-pending'}">${r.status.toUpperCase()}</span>
                        </div>
                    </div>
                    
                    <!-- 3-Step Visual Progress Stepper -->
                    <div class="stepper-wrapper">
                        <div class="stepper-track">
                            <div class="stepper-step completed">
                                <div class="stepper-circle">✓</div>
                                <div class="stepper-label">1. Submitted</div>
                                <div class="stepper-desc">Request received</div>
                            </div>
                            <div class="stepper-step ${isCompleted ? 'completed' : isApproved ? 'active' : isDeclined ? 'declined' : ''}">
                                <div class="stepper-circle">${isCompleted ? '✓' : isApproved ? '⏳' : isDeclined ? '✗' : '2'}</div>
                                <div class="stepper-label">${isDeclined ? 'Declined' : '2. Approved'}</div>
                                <div class="stepper-desc">${isApproved ? 'Mortuary team assigned' : isDeclined ? 'Requirements unmet' : 'Under admin review'}</div>
                            </div>
                            <div class="stepper-step ${isCompleted ? 'completed active' : ''}">
                                <div class="stepper-circle">${isCompleted ? '✓' : '3'}</div>
                                <div class="stepper-label">3. Completed</div>
                                <div class="stepper-desc">${isCompleted ? 'Services fulfilled' : 'Final completion'}</div>
                            </div>
                        </div>
                    </div>
                </div>`;
            });
            html += `</div></div>`;
        }

        document.getElementById('pageContent').innerHTML = html;

        // Initialize Live Second-by-Second Countdown Tick
        if (window.benefitCountdownTimer) {
            clearInterval(window.benefitCountdownTimer);
        }

        const countdownContainer = document.getElementById('countdownTimerContainer');
        if (!me.contestability_end) {
            if (countdownContainer) {
                countdownContainer.innerHTML = '<p style="color:#e2e8f0;text-align:center;">Your contestability end date is not on file. Please contact the office.</p>';
            }
            return;
        }

        const endTimestampMs = me.contestability_end_timestamp ? (me.contestability_end_timestamp * 1000) : endDate.getTime();
        const startTimestampMs = me.membership_date_timestamp ? (me.membership_date_timestamp * 1000) : startDate.getTime();

        function tickBenefitCountdown() {
            const container = document.getElementById('countdownTimerContainer');
            if (!container) {
                clearInterval(window.benefitCountdownTimer);
                return;
            }

            const nowMs = Date.now();
            const diffMs = endTimestampMs - nowMs;

            if (elig) {
                container.innerHTML = `
                    <div class="countdown-unlocked-box">
                        <div style="font-size:2.6rem; margin-bottom:6px;">🎉</div>
                        <div class="countdown-unlocked-title">Full Benefits Unlocked!</div>
                        <p style="color:#e2e8f0; font-size:0.9rem; margin:0;">
                            Your 1-year contestability period has matured. You are fully eligible for the complete ₱45,000 memorial package.
                        </p>
                    </div>
                `;
                clearInterval(window.benefitCountdownTimer);
                return;
            }

            if (diffMs <= 0) {
                clearInterval(window.benefitCountdownTimer);
                container.innerHTML = '<p style="color:#e2e8f0;text-align:center;">Checking your eligibility…</p>';
                api('api/get_eligible_check.php').then(eligibility => {
                    if (eligibility.eligible) {
                        renderMemberDashboard();
                        return;
                    }

                    const message = !eligibility.endDate
                        ? 'Your contestability end date is not on file. Please contact the office.'
                        : eligibility.status !== 'active'
                            ? 'The contestability date has passed, but your membership must be active before full benefits unlock.'
                            : 'Your benefits are not yet confirmed. Refresh the page or contact the office.';
                    container.innerHTML = `<p style="color:#e2e8f0;text-align:center;">${message}</p>`;
                }).catch(() => {
                    container.innerHTML = '<p style="color:#e2e8f0;text-align:center;">Eligibility could not be confirmed. Refresh the page to try again.</p>';
                });
                return;
            }

            const totalSpan = Math.max(1, endTimestampMs - startTimestampMs);
            const elapsedSpan = Math.max(0, nowMs - startTimestampMs);
            const livePct = Math.min(100, Math.round((elapsedSpan / totalSpan) * 100));

            const totalSecs = Math.floor(diffMs / 1000);
            const d = Math.floor(totalSecs / 86400);
            const h = Math.floor((totalSecs % 86400) / 3600);
            const m = Math.floor((totalSecs % 3600) / 60);
            const s = totalSecs % 60;

            const elD = document.getElementById('cdDays');
            const elH = document.getElementById('cdHours');
            const elM = document.getElementById('cdMinutes');
            const elS = document.getElementById('cdSeconds');
            const elProg = document.getElementById('cdProgressFill');
            const elTxt = document.getElementById('cdPercentText');

            if (elD) elD.textContent = String(d).padStart(2, '0');
            if (elH) elH.textContent = String(h).padStart(2, '0');
            if (elM) elM.textContent = String(m).padStart(2, '0');
            if (elS) elS.textContent = String(s).padStart(2, '0');
            if (elProg) elProg.style.width = livePct + '%';
            if (elTxt) elTxt.textContent = livePct + '% Completed';
        }

        tickBenefitCountdown();
        window.benefitCountdownTimer = setInterval(tickBenefitCountdown, 1000);

    } catch (e) {
        console.error('Dashboard Error:', e);
        document.getElementById('pageContent').innerHTML = `
            <div class="welcome-banner">
                <div class="welcome-content">
                    <h2>Oops!</h2>
                    <p>There was a problem loading your dashboard.</p>
                    <div style="background:rgba(255,255,255,0.1);padding:10px;border-radius:8px;margin-top:10px;font-family:monospace;font-size:0.8rem;">
                        ${e.message || 'Unknown error'}
                    </div>
                </div>
            </div>`;
    }
}

// ============= MEMBER: REQUEST SERVICE =============
async function renderMemberServices() {
    let elig;
    try {
        elig = await api('api/get_eligible_check.php');
    } catch (e) {
        console.error('Eligibility check failed:', e);
        document.getElementById('pageContent').innerHTML = '<div class="request-card"><div class="empty-state"><div class="empty-icon">⚠️</div><p>Could not check eligibility. Please try again.</p></div></div>';
        return;
    }
    if (!elig || elig.error || !elig.eligible) {
        const endDate = elig && elig.endDate ? new Date(elig.endDate) : new Date();
        const now = new Date();
        const daysLeft = Math.max(0, Math.ceil((endDate - now) / (1000 * 60 * 60 * 24)));
        document.getElementById('pageContent').innerHTML = `<div class="request-card"><div class="service-locked">
            <div class="lock-icon">🔒</div>
            <h3>Service Requests Locked</h3>
            <p>You must complete the <strong>1-year contestability period</strong> before you can request memorial services.</p>
            <div class="progress-card" style="text-align:left;margin:20px 0;">
                <div class="progress-header"><h4>⏳ Contestability Progress</h4><span class="progress-pct">${Math.min(100, Math.round(((365 - daysLeft) / 365) * 100))}%</span></div>
                <div class="progress-track"><div class="progress-fill" style="width:${Math.min(100, Math.round(((365 - daysLeft) / 365) * 100))}%"></div></div>
                <div class="progress-labels"><span>📅 Started</span><span>🎯 ${daysLeft} days remaining</span><span>🏁 ${elig.endDate}</span></div>
            </div>
            <div style="background:var(--warning-bg);border:1px solid rgba(212,150,10,0.2);border-radius:var(--radius);padding:14px;font-size:0.85rem;color:var(--warning);">
                <strong>⚠️ Note:</strong> Your contestability period ends on <strong>${elig.endDate}</strong>. Once completed, you will be able to request services.
            </div>
        </div></div>`;
        return;
    }
    let memberRequests;
    try {
        memberRequests = await api('api/get_member_requests.php');
        if (!Array.isArray(memberRequests)) {
            throw new Error('Could not load your service request status.');
        }
    } catch (error) {
        console.error('Service request status failed:', error);
        document.getElementById('pageContent').innerHTML = '<div class="request-card"><div class="empty-state"><div class="empty-icon">⚠️</div><p>Could not load your service request status. Please try again.</p></div></div>';
        return;
    }
    const latestRequest = memberRequests[0];
    if (latestRequest && latestRequest.waiting_for_response) {
        const responseWaitUntil = new Date(latestRequest.response_wait_until);
        const waitUntilLabel = Number.isNaN(responseWaitUntil.getTime())
            ? '24 hours after your request was submitted'
            : responseWaitUntil.toLocaleString();
        document.getElementById('pageContent').innerHTML = `<div class="request-card">
            <h3>🕯️ Request Memorial Service</h3>
            <div style="background:var(--warning-bg);border:1px solid rgba(212,150,10,0.2);border-radius:var(--radius);padding:16px;margin-top:16px;color:var(--warning);">
                <strong>⏳ Waiting for response</strong>
                <p style="margin:8px 0 0;">Your service request is pending. Please wait for a response. If no response is received within 24 hours, you may submit another request.</p>
                <p style="margin:8px 0 0;">You can submit again after: <strong>${waitUntilLabel}</strong></p>
            </div>
        </div>`;
        return;
    }
    document.getElementById('pageContent').innerHTML = `<div class="request-card"><h3>🕯️ Request Memorial Service</h3><p style="color:var(--text-secondary);font-size:0.88rem;margin-bottom:20px;">Submit a request for our Complete Memorial Package.</p>
    <div style="background:var(--success-bg);border:1px solid rgba(45,138,84,0.2);border-radius:var(--radius);padding:14px;margin-bottom:16px;font-size:0.85rem;color:var(--success);"><strong>✅ Eligible:</strong> You have completed the 1-year contestability period.</div>
    <div class="service-option selected"><h4>🏛️ Complete Memorial Package</h4><p>Full memorial service including chapel, casket, flowers, transportation, and burial arrangements.</p></div>
    <div style="margin-top:20px;padding:18px;border:1.5px dashed #cbd5e1;border-radius:12px;background:#f8fafc;">
        <label style="font-weight:700;font-size:0.9rem;display:block;margin-bottom:8px;">📄 Upload Death Certificate <span style="color:#dc2626;">(Required)</span></label>
        <p style="font-size:0.82rem;color:#64748b;margin-bottom:10px;">Please upload a clear photo or scan of the death certificate as proof for the service request. Accepted formats: JPG, PNG, WebP (max 5 MB).</p>
        <input type="file" id="deathCertInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
        <div id="deathCertPreview" style="display:none;margin-top:10px;"><img id="deathCertImg" style="max-width:100%;max-height:220px;border-radius:10px;border:1px solid #e2e8f0;object-fit:contain;" src="" alt="Death Certificate Preview"></div>
        <button type="button" class="btn btn-outline btn-sm" id="uploadCertBtn" style="margin-top:4px;">📎 Choose Image</button>
        <span id="certFileName" style="margin-left:10px;font-size:0.82rem;color:#64748b;"></span>
    </div>
    <button class="btn btn-primary btn-full" id="submitRequestBtn" style="margin-top:16px;">Submit Request</button></div>`;

    let deathCertBase64 = null;
    document.getElementById('uploadCertBtn').onclick = () => document.getElementById('deathCertInput').click();
    document.getElementById('deathCertInput').onchange = (e) => {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) {
            e.target.value = '';
            toast('This image is larger than 5 MB. Choose a smaller JPG, PNG, or WebP image.', 'error');
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            e.target.value = '';
            toast('Choose a JPG, PNG, or WebP image for the death certificate.', 'error');
            return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
            deathCertBase64 = ev.target.result;
            document.getElementById('deathCertImg').src = deathCertBase64;
            document.getElementById('deathCertPreview').style.display = 'block';
            document.getElementById('certFileName').textContent = file.name;
        };
        reader.readAsDataURL(file);
    };
    document.getElementById('submitRequestBtn').onclick = async () => {
        if (!deathCertBase64) { toast('Please upload the death certificate image first', 'error'); return; }
        const btn = document.getElementById('submitRequestBtn');
        btn.disabled = true; btn.textContent = 'Submitting…';
        const res = await api('api/add_service_request.php', 'POST', { memberName: currentUser.username, deathCertificate: deathCertBase64 });
        if (res.success) { toast(res.message || 'Service request submitted successfully!'); switchPage('memberDashboard'); }
        else if (res.waiting_for_response) { toast(res.message || 'Your service request is waiting for a response.', 'info'); switchPage('memberServices'); }
        else { toast(res.message || 'Request failed', 'error'); btn.disabled = false; btn.textContent = 'Submit Request'; }
    };
}

// ============= MEMBER: PROFILE =============
async function renderMemberProfile() {
    const me = await api('api/get_current_member.php');
    if (me.error) { document.getElementById('pageContent').innerHTML = '<div class="empty-state"><div class="empty-icon">⚠️</div><p>Could not load profile.</p></div>'; return; }
    currentUser.profile_image = me.profile_image || null;
    sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
    renderUserAvatar();
    const beneficiaries = me.beneficiaries || [];

    let bRows = '';
    if (beneficiaries.length > 0) {
        beneficiaries.forEach((b, i) => {
            const age = b.date_of_birth ? Math.floor((Date.now() - new Date(b.date_of_birth).getTime()) / 31557600000) : '—';
            bRows += `<tr><td>${i+1}</td><td><strong>${b.first_name} ${b.middle_name || ''} ${b.last_name}</strong></td><td>${b.relation || '—'}</td><td>${b.date_of_birth || '—'}</td><td>${age}</td><td>${b.civil_status || '—'}</td><td>${b.cellphone || '—'}</td></tr>`;
        });
    } else {
        bRows = `<tr><td colspan="7" style="text-align:center;padding:20px;color:#999;">No beneficiaries registered</td></tr>`;
    }

    const avatarUrl = me.profile_image ? me.profile_image : 'assets/default_avatar.png';
    const html = `
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; background:white; padding:20px; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.05);">
        <div style="display:flex; align-items:center; gap:20px;">
            <div style="position:relative;">
                <img id="profileImgPreview" src="${avatarUrl}" style="width:100px; height:100px; border-radius:50%; object-fit:cover; border:3px solid var(--primary); box-shadow:0 4px 12px rgba(0,0,0,0.1);" onerror="this.src='assets/default_avatar.png'">
                <label for="profileUploadInput" style="position:absolute; bottom:0; right:0; background:var(--primary); color:white; width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; cursor:pointer; box-shadow:0 2px 5px rgba(0,0,0,0.2); transition:0.2s;" title="Change Profile Picture">
                    📷
                </label>
                <input type="file" id="profileUploadInput" accept="image/*" style="display:none;">
            </div>
            <div>
                <h2 style="margin:0; font-size:1.5rem; color:#1e293b;">${me.first_name} ${me.last_name}</h2>
                <p style="margin:4px 0 0 0; color:#64748b; font-size:0.9rem;">Member ID: <strong>${me.member_id}</strong></p>
                <p style="margin:2px 0 0 0; color:#64748b; font-size:0.85rem; font-weight:600;"><span style="color:${me.status==='active'?'var(--success)':'var(--warning)'};">${me.status.toUpperCase()}</span></p>
            </div>
        </div>
        <button class="btn btn-primary" onclick="showEditProfileModal(null)">✏️ Edit My Information</button>
    </div>
    <div class="info-grid">
        <div class="info-card">
            <div class="card-header-with-icon"><span class="card-icon">👤</span><h4>Personal Information</h4></div>
            <div class="info-list">
                <div class="info-item"><span class="label">Full Name</span><span class="value">${me.first_name} ${me.middle_name ? me.middle_name + ' ' : ''}${me.last_name}</span></div>
                <div class="info-item"><span class="label">Nickname</span><span class="value">${me.nickname || '—'}</span></div>
                <div class="info-item"><span class="label">Member ID</span><span class="value"><code>${me.member_id}</code></span></div>
                <div class="info-item"><span class="label">Sex</span><span class="value">${me.sex || '—'}</span></div>
                <div class="info-item"><span class="label">Civil Status</span><span class="value">${me.civil_status || '—'}</span></div>
                <div class="info-item"><span class="label">Date of Birth</span><span class="value">${me.date_of_birth || '—'}</span></div>
                <div class="info-item"><span class="label">Religion</span><span class="value">${me.religion || '—'}</span></div>
                <div class="info-item"><span class="label">Occupation</span><span class="value">${me.occupation || '—'}</span></div>
                <div class="info-item"><span class="label">Contact</span><span class="value">${me.cellphone || me.contact || '—'}</span></div>
                <div class="info-item"><span class="label">Username</span><span class="value">${me.username || '—'}</span></div>
                <div class="info-item"><span class="label">Valid ID No.</span><span class="value">${me.valid_id_no || '—'}</span></div>
            </div>
        </div>
        <div class="info-card">
            <div class="card-header-with-icon"><span class="card-icon">📅</span><h4>Plan & Timeline</h4></div>
            <div class="info-list">
                <div class="info-item"><span class="label">Status</span><span class="value" style="color:${me.status==='active'?'var(--success)':'var(--warning)'}; font-weight:700;">${me.status}</span></div>
                <div class="info-item"><span class="label">Membership Date</span><span class="value">${me.membership_date || '—'}</span></div>
                <div class="info-item"><span class="label">Insurance Avail Date</span><span class="value">${me.insurance_avail_date || '—'}</span></div>
                <div class="info-item"><span class="label">Contestability End</span><span class="value">${me.contestability_end || '—'}</span></div>
                <div class="info-item"><span class="label">Package</span><span class="value">${me.membership_type || 'Regular'}</span></div>
            </div>
            <div style="margin-top:20px; border-top:1px solid var(--border); padding-top:16px;">
                <div class="card-header-with-icon"><span class="card-icon">☎️</span><h4>Office Contact</h4></div>
                <div class="info-list">
                    <div class="info-item"><span class="label">Office</span><span class="value">MemorialLife HQ</span></div>
                    <div class="info-item"><span class="label">Hours</span><span class="value">Mon-Fri, 8AM - 5PM</span></div>
                </div>
            </div>
        </div>
    </div>
    <div class="table-card" style="margin-top:20px;">
        <div class="table-header" style="display:flex; justify-content:space-between; align-items:center;"><h3>👥 Beneficiaries (${beneficiaries.length})</h3><input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:150px;"></div>
        <div class="table-scroll"><table><thead><tr><th>#</th><th>Name</th><th>Relation</th><th>Birth Date</th><th>Age</th><th>Civil Status</th><th>Contact</th></tr></thead><tbody>${bRows}</tbody></table></div>
    </div>`;

    document.getElementById('pageContent').innerHTML = html;

    const profileInput = document.getElementById('profileUploadInput');
    if (profileInput) {
        profileInput.onchange = async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            const profilePreview = document.getElementById('profileImgPreview');
            const previousImage = me.profile_image || 'assets/default_avatar.png';

            try {
                toast('Uploading profile picture...', 'info');
                profilePreview.src = await uploadCurrentProfileImage(file);
                toast('Profile picture updated!');
            } catch (error) {
                profilePreview.src = previousImage;
                toast(error.message || 'Upload failed', 'error');
            } finally {
                profileInput.value = '';
            }
        };
    }
}

// ============= MEMBER: PAYMENT TRACKING BOOK & MONTH-BY-MONTH LEDGER =============
async function renderMemberPayments() {
    let tracking, status, payments;
    try {
        [tracking, status, payments] = await Promise.all([
            api('api/get_member_tracking.php'),
            api('api/get_payment_status.php'),
            api('api/get_payments.php')
        ]);
    } catch (e) {
        document.getElementById('pageContent').innerHTML = '<div class="empty-state"><div class="empty-icon">⚠️</div><p>Could not load payment tracking book. Please try again.</p></div>';
        return;
    }
    if (!tracking || tracking.error) {
        document.getElementById('pageContent').innerHTML = '<div class="empty-state"><div class="empty-icon">⚠️</div><p>' + (tracking?.error || 'No tracking data found.') + '</p></div>';
        return;
    }

    const p = tracking.profile;
    const history = tracking.history || [];
    const fee = parseFloat(status?.monthlyFee) || 375;

    const statusColor = p.payment_status === 'Paid' ? 'var(--success)' : p.payment_status === 'Overdue' ? '#dc2626' : '#d97706';
    const statusBg = p.payment_status === 'Paid' ? 'var(--success-bg)' : p.payment_status === 'Overdue' ? '#fef2f2' : '#fefce8';

    // Build month-by-month list
    const allMonths = [];
    const paymentMap = {};
    if (Array.isArray(payments)) {
        payments.forEach(pay => {
            if (pay.month_covered) {
                if (!paymentMap[pay.month_covered] || pay.status === 'paid' || pay.status === 'verified') {
                    paymentMap[pay.month_covered] = pay;
                }
            }
        });
    }

    const currentYm = new Date().toISOString().substring(0, 7);
    const startYm = (status?.startDate ? status.startDate.substring(0, 7) : currentYm);
    let startDateObj = new Date(startYm + '-01');
    let endDateObj = new Date();
    endDateObj = new Date(endDateObj.getFullYear(), endDateObj.getMonth(), 1);

    if (startDateObj > endDateObj) {
        endDateObj = new Date(startDateObj.getFullYear(), startDateObj.getMonth(), 1);
    }

    if (Array.isArray(payments)) {
        payments.forEach(pay => {
            if (pay.month_covered) {
                const pm = new Date(pay.month_covered + '-01');
                if (pm > endDateObj) endDateObj = new Date(pm.getFullYear(), pm.getMonth(), 1);
            }
        });
    }

    const iter = new Date(startDateObj.getFullYear(), startDateObj.getMonth(), 1);
    while (iter <= endDateObj) {
        allMonths.push(iter.getFullYear() + '-' + String(iter.getMonth() + 1).padStart(2, '0'));
        iter.setMonth(iter.getMonth() + 1);
    }

    function fmtMonth(ym) {
        const [y, m] = ym.split('-');
        const names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return names[parseInt(m, 10) - 1] + ' ' + y;
    }

    // Build month-by-month schedule rows
    let scheduleRows = '';
    allMonths.forEach((mKey, idx) => {
        const pay = paymentMap[mKey];
        const isFirst = (idx === 0);
        const due = (isFirst && status?.entryAmount > 0) ? status.entryAmount : fee;
        const paid = pay ? parseFloat(pay.amount || 0) : 0;
        const balance = Math.max(0, due - paid);

        let badgeHtml = '';
        let rowBg = '';
        if (pay && (pay.status === 'paid' || pay.status === 'verified')) {
            badgeHtml = '<span class="status-tag status-paid" style="background:#e8f5ed;color:#16a34a;border:1px solid #86efac;font-weight:700;padding:4px 10px;border-radius:20px;font-size:0.75rem;letter-spacing:0.5px;">✓ PAID</span>';
            rowBg = 'background:#fcfdfc;';
        } else if (pay && pay.status === 'pending') {
            badgeHtml = '<span class="status-tag status-pending" style="background:#fefce8;color:#d97706;border:1px solid #fde047;font-weight:700;padding:4px 10px;border-radius:20px;font-size:0.75rem;letter-spacing:0.5px;">⏳ PENDING VERIFICATION</span>';
            rowBg = 'background:#fffefb;';
        } else if (mKey < currentYm) {
            badgeHtml = '<span class="status-tag status-overdue" style="background:#fef2f2;color:#dc2626;border:1px solid #fca5a5;font-weight:700;padding:4px 10px;border-radius:20px;font-size:0.75rem;letter-spacing:0.5px;">⚠️ OVERDUE</span>';
            rowBg = 'background:#fffafa;';
        } else if (mKey === currentYm) {
            badgeHtml = '<span class="status-tag status-due" style="background:#eff6ff;color:#2563eb;border:1px solid #bfdbfe;font-weight:700;padding:4px 10px;border-radius:20px;font-size:0.75rem;letter-spacing:0.5px;">📅 DUE THIS MONTH</span>';
            rowBg = 'background:#f8faff;';
        } else {
            badgeHtml = '<span class="status-tag status-upcoming" style="background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;font-weight:600;padding:4px 10px;border-radius:20px;font-size:0.75rem;letter-spacing:0.5px;">⚪ UPCOMING</span>';
        }

        const datePaidStr = pay?.payment_date || '—';
        const methodStr = escapeHtml(getPaymentMethodLabel(pay));
        const refStr = pay?.reference_no ? `<code style="font-size:0.75rem;">${pay.reference_no}</code>` : '—';

        scheduleRows += `<tr style="${rowBg}">
            <td style="font-weight:700;color:#64748b;">${idx + 1}</td>
            <td style="font-weight:700;color:var(--text);">${fmtMonth(mKey)}</td>
            <td style="font-weight:600;">₱${due.toFixed(2)}</td>
            <td style="font-weight:700;color:${paid > 0 ? '#16a34a' : '#64748b'};">${paid > 0 ? '₱' + paid.toFixed(2) : '—'}</td>
            <td style="font-weight:700;color:${balance > 0 ? '#dc2626' : '#16a34a'};">${balance > 0 ? '₱' + balance.toFixed(2) : '₱0.00'}</td>
            <td>${badgeHtml}</td>
            <td style="font-size:0.85rem;">${datePaidStr}</td>
            <td style="font-size:0.85rem;">${methodStr}</td>
            <td>${refStr}</td>
        </tr>`;
    });

    let historyRows = '';
    if (history.length === 0) {
        historyRows = '<tr><td colspan="9" style="text-align:center;padding:30px;color:#94a3b8;">No payment transactions recorded yet.</td></tr>';
    } else {
        history.forEach(tx => {
            const statusCol = tx.status === 'Completed' || tx.status === 'Paid' || tx.status === 'Verified' ? '#16a34a' : tx.status === 'Overdue' || tx.status === 'Failed' ? '#dc2626' : '#d97706';
            historyRows += `<tr>
                <td><code style="font-size:0.78rem;">${tx.transaction_id}</code></td>
                <td>${tx.member_id}</td>
                <td style="font-weight:700;">₱${parseFloat(tx.amount).toLocaleString('en-PH', {minimumFractionDigits:2})}</td>
                <td>${tx.payment_date || '—'}</td>
                <td>${escapeHtml(tx.payment_method || '—')}</td>
                <td><code style="font-size:0.78rem;">${tx.reference_no || '—'}</code></td>
                <td>${tx.payment_type || '—'}</td>
                <td><span style="color:${statusCol};font-weight:600;">${tx.status}</span></td>
                <td style="font-size:0.8rem;color:#64748b;">${tx.remarks || '—'}</td>
            </tr>`;
        });
    }

    document.getElementById('pageContent').innerHTML = `
    <!-- Top Financial KPI Cards -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:22px;">
        <div style="background:linear-gradient(135deg,#1e3a5f,#2563eb);color:white;border-radius:14px;padding:18px;">
            <div style="font-size:0.75rem;opacity:0.8;margin-bottom:6px;">MEMBER ID</div>
            <div style="font-weight:700;font-size:0.95rem;">${p.member_id}</div>
            <div style="font-size:0.8rem;opacity:0.75;margin-top:4px;">${p.name}</div>
        </div>
        <div style="background:linear-gradient(135deg,#065f46,#059669);color:white;border-radius:14px;padding:18px;">
            <div style="font-size:0.75rem;opacity:0.8;margin-bottom:6px;">TOTAL AMOUNT PAID</div>
            <div style="font-weight:800;font-size:1.3rem;">₱${p.total_amount_paid.toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
        </div>
        <div style="background:linear-gradient(135deg,#7c2d12,#dc2626);color:white;border-radius:14px;padding:18px;">
            <div style="font-size:0.75rem;opacity:0.8;margin-bottom:6px;">OUTSTANDING BALANCE</div>
            <div style="font-weight:800;font-size:1.3rem;">₱${p.outstanding_balance.toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
        </div>
        <div style="background:${statusBg};border:1.5px solid ${statusColor}33;border-radius:14px;padding:18px;display:flex;flex-direction:column;justify-content:space-between;">
            <div>
                <div style="font-size:0.75rem;color:#64748b;margin-bottom:4px;">PAYMENT STATUS</div>
                <div style="font-weight:800;font-size:1.1rem;color:${statusColor};">${p.payment_status}</div>
                <div style="font-size:0.78rem;color:#64748b;margin-top:2px;">Next due: ${p.next_payment_due_date}</div>
            </div>
            <button class="btn btn-primary btn-sm" onclick="showMemberPayModal()" style="margin-top:10px;padding:6px 12px;font-size:0.82rem;">💳 Payment options</button>
        </div>
    </div>

    <!-- Live Month-by-Month Payment History -->
    <div class="table-card" style="margin-bottom:24px;">
        <div class="table-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 style="margin:0;">🗓️ Live Month-by-Month Payment History</h3>
                <p style="font-size:0.82rem;color:var(--text-secondary);margin:4px 0 0 0;">Track every monthly installment, real-time verification status, and outstanding dues.</p>
            </div>
            <div style="display:flex;gap:10px;align-items:center;">
                <input type="text" placeholder="Search month..." onkeyup="filterTable(this)" style="padding:6px 12px;border:1px solid var(--border);border-radius:6px;font-size:0.85rem;min-width:140px;">
                <span class="badge badge-pending">Online payment paused</span>
            </div>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Month Covered</th>
                        <th>Amount Due</th>
                        <th>Amount Paid</th>
                        <th>Balance</th>
                        <th>Payment Status</th>
                        <th>Date Paid</th>
                        <th>Method</th>
                        <th>Reference No.</th>
                    </tr>
                </thead>
                <tbody>${scheduleRows}</tbody>
            </table>
        </div>
    </div>

    <!-- Payment Transaction Log -->
    <div class="table-card" style="margin-bottom:24px;">
        <div class="table-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h3 style="margin:0;">📜 Transaction Records (${history.length})</h3>
                <p style="font-size:0.82rem;color:var(--text-secondary);margin:4px 0 0 0;">Official payment transactions submitted to MemorialLife accounting.</p>
            </div>
            <input type="text" placeholder="Search transactions..." onkeyup="filterTable(this)" style="padding:6px 12px;border:1px solid var(--border);border-radius:6px;font-size:0.85rem;min-width:160px;">
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Transaction ID</th><th>Member ID</th><th>Amount</th><th>Payment Date</th>
                        <th>Method</th><th>Reference No.</th><th>Type</th><th>Status</th><th>Remarks</th>
                    </tr>
                </thead>
                <tbody>${historyRows}</tbody>
            </table>
        </div>
    </div>`;
}

// ============= MEMBER: PAYMENTS LEDGER (LEGACY) =============
async function renderMemberPaymentsLedger() {
    const status = await api('api/get_payment_status.php');
    const payments = await api('api/get_payments.php');
    const fee = parseFloat(status.monthlyFee) || 375;

    // Build all months from start to current or latest paid month
    const allMonths = [];
    if (status.startDate) {
        // status.startDate is YYYY-MM-DD, slice to YYYY-MM
        const start = new Date(status.startDate.substring(0, 7) + '-01');
        let end = new Date();
        end = new Date(end.getFullYear(), end.getMonth(), 1);
        
        if (start > end) {
            end = new Date(start.getFullYear(), start.getMonth(), 1);
        }
        
        payments.forEach(p => {
            if (p.month_covered) {
                const pMonth = new Date(p.month_covered + '-01');
                if (pMonth > end) {
                    end = new Date(pMonth.getFullYear(), pMonth.getMonth(), 1);
                }
            }
        });

        const iter = new Date(start.getFullYear(), start.getMonth(), 1);
        while (iter <= end) {
            allMonths.push(iter.getFullYear() + '-' + String(iter.getMonth() + 1).padStart(2, '0'));
            iter.setMonth(iter.getMonth() + 1);
        }
    }

    // Map payments by month_covered
    const paymentMap = {};
    payments.forEach(p => {
        // If multiple payments for same month, use the latest or prioritize paid/verified
        if (!paymentMap[p.month_covered] || (p.status === 'paid' || p.status === 'verified')) {
            paymentMap[p.month_covered] = p;
        }
    });

    // Format month label like "Jan 2026"
    function fmtMonth(ym) {
        const [y, m] = ym.split('-');
        const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return months[parseInt(m) - 1] + ' ' + y;
    }

    // Calculate totals
    let totalDue = 0, totalPaid = 0, totalBalance = 0;

    // Build spreadsheet rows
    let rows = '';
    allMonths.forEach((month, idx) => {
        const p = paymentMap[month];
        const isFirstMonth = (idx === 0);
        const due = (isFirstMonth && status.entryAmount > 0) ? status.entryAmount : fee;
        const paid = p ? parseFloat(p.amount) : 0;
        const balance = due - paid;
        totalDue += due;
        totalPaid += paid;
        totalBalance += balance;

        let rowClass = '';
        let statusCell = '';
        let datePaid = '';

        if (p && (p.status === 'paid' || p.status === 'verified')) {
            rowClass = 'xl-row-paid';
            statusCell = `<span class="xl-badge xl-badge-paid">✓ PAID</span>`;
            datePaid = p.payment_date || '';
        } else if (p && p.status === 'pending') {
            rowClass = 'xl-row-pending';
            statusCell = `<span class="xl-badge xl-badge-pending">⏳ PENDING</span>`;
            datePaid = p.payment_date || '';
        } else {
            rowClass = 'xl-row-unpaid';
            statusCell = `<span class="xl-badge xl-badge-unpaid">✗ UNPAID</span>`;
            datePaid = '—';
        }

        rows += `<tr class="${rowClass}">
            <td class="xl-cell xl-cell-num">${idx + 1}</td>
            <td class="xl-cell xl-cell-month">${fmtMonth(month)}</td>
            <td class="xl-cell xl-cell-money">₱${due.toFixed(2)}</td>
            <td class="xl-cell xl-cell-money">${paid > 0 ? '₱' + paid.toFixed(2) : '—'}</td>
            <td class="xl-cell xl-cell-money ${balance > 0 ? 'xl-cell-negative' : ''}">${balance > 0 ? '₱' + balance.toFixed(2) : '₱0.00'}</td>
            <td class="xl-cell xl-cell-center">${datePaid}</td>
            <td class="xl-cell xl-cell-center">${statusCell}</td>
        </tr>`;
    });

    // Build the full HTML
    let html = '';

    // Summary bar
    html += `<div class="xl-summary-bar">
        <div class="xl-summary-item">
            <div class="xl-summary-icon" style="background:#e8f5ed;">💰</div>
            <div><div class="xl-summary-val" style="color:var(--success);">₱${totalPaid.toFixed(2)}</div><div class="xl-summary-lbl">Total Paid</div></div>
        </div>
        <div class="xl-summary-item">
            <div class="xl-summary-icon" style="background:#fef0e0;">📊</div>
            <div><div class="xl-summary-val">₱${totalDue.toFixed(2)}</div><div class="xl-summary-lbl">Total Due</div></div>
        </div>
        <div class="xl-summary-item">
            <div class="xl-summary-icon" style="background:${totalBalance > 0 ? '#fde8e8' : '#e8f5ed'};">${totalBalance > 0 ? '⚠️' : '✅'}</div>
            <div><div class="xl-summary-val" style="color:${totalBalance > 0 ? 'var(--danger)' : 'var(--success)'};">₱${totalBalance.toFixed(2)}</div><div class="xl-summary-lbl">Balance</div></div>
        </div>
        <div class="xl-summary-item">
            <div class="xl-summary-icon" style="background:#e8ecf5;">📅</div>
            <div><div class="xl-summary-val">${status.totalPaid} / ${allMonths.length}</div><div class="xl-summary-lbl">Months Paid</div></div>
        </div>
    </div>`;

    // Payment due banner removed per user request

    // Excel-style spreadsheet
    html += `<div class="xl-spreadsheet">
        <div class="xl-toolbar">
            <div class="xl-toolbar-left" style="display:flex; align-items:center; gap:10px;">
                <span class="xl-sheet-icon">📊</span>
                <h3>Payment Ledger</h3>
                <input type="text" placeholder="Search records..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid #c0c0c0; border-radius:4px; font-size:0.85rem; min-width:150px;">
            </div>
            <div class="xl-toolbar-right">
                <span class="xl-cell-ref">A1</span>
                <span class="xl-formula-bar">Monthly Fee = ₱${fee.toFixed(2)}</span>
            </div>
        </div>
        <div class="xl-table-wrap">
            <table class="xl-table">
                <thead>
                    <tr class="xl-header">
                        <th class="xl-th xl-th-num">#</th>
                        <th class="xl-th">MONTH</th>
                        <th class="xl-th xl-th-money">DUE</th>
                        <th class="xl-th xl-th-money">PAID</th>
                        <th class="xl-th xl-th-money">BALANCE</th>
                        <th class="xl-th xl-th-center">DATE PAID</th>
                        <th class="xl-th xl-th-center">STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows || '<tr><td colspan="7" class="xl-cell" style="text-align:center;padding:30px;color:#999;">No payment records yet</td></tr>'}
                </tbody>
                <tfoot>
                    <tr class="xl-totals-row">
                        <td class="xl-cell xl-cell-total" colspan="2">TOTALS</td>
                        <td class="xl-cell xl-cell-total xl-cell-money">₱${totalDue.toFixed(2)}</td>
                        <td class="xl-cell xl-cell-total xl-cell-money" style="color:var(--success);">₱${totalPaid.toFixed(2)}</td>
                        <td class="xl-cell xl-cell-total xl-cell-money ${totalBalance > 0 ? 'xl-cell-negative' : ''}">${totalBalance > 0 ? '₱' + totalBalance.toFixed(2) : '₱0.00'}</td>
                        <td class="xl-cell xl-cell-total" colspan="2" style="text-align:center;font-size:0.78rem;color:#666;">
                            ${status.totalPaid} paid · ${(status.pendingMonths||[]).length} pending · ${status.totalUnpaid} unpaid
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="xl-sheet-tabs">
            <div class="xl-tab xl-tab-active">📋 Payment Ledger</div>
            <div class="xl-tab" onclick="showMemberPayModal()" style="cursor:pointer;">💳 Payment options</div>
        </div>
    </div>`;

    // Payment Info Card
    html += `<div class="payment-card">
        <h3>🏢 Offline & Direct Payment Methods</h3>
        <p style="font-size:0.9rem; color:var(--text-secondary); margin-bottom:12px;">Monthly Plan Fee: <strong>₱${fee.toFixed(2)}</strong></p>
        <ul style="font-size:0.85rem; color:var(--text-secondary); margin-left:20px; line-height:1.8;">
            <li><strong>In-person cash:</strong> Visit our main office and pay directly to an authorized cashier.</li>
            <li><strong>Online payments:</strong> GCash and bank submissions are paused until a provider can verify transactions directly. Do not submit payment references or screenshots through this system.</li>
        </ul>
        <button class="btn btn-outline btn-full" style="margin-top:16px;" onclick="showMemberPayModal()">Why are online payments paused?</button>
    </div>`;

    document.getElementById('pageContent').innerHTML = html;
}

window.showMemberPayModal = function () {
    toast('Online GCash and bank payments are paused. Please pay in person to an authorized cashier.', 'error');
};

// ============= ADMIN: PAYMENTS & COLLECTION SYSTEM =============
async function renderAdminPayments() {
    try {
        const analytics = await api('api/get_payment_analytics.php');
        const monitoringList = await api('api/get_payment_monitoring.php');
        const allPayments = await api('api/get_payments.php');

        function fmt(num) {
            return (parseFloat(num) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        let html = `
        <div class="dashboard-logo-header">
            <img src="assets/officelogo.png" alt="MemorialLife Logo" class="dashboard-logo-circle">
            <h2 class="dashboard-logo-title">ADMINISTRATOR PAYMENT TRACKING & COLLECTION SYSTEM</h2>
            <p class="dashboard-logo-subtitle">Real-Time Financial Monitoring, Verification & Collection Management</p>
        </div>

        <!-- 1. Top Summary Cards -->
        <div class="cards-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:16px; margin-bottom:24px;">
            <div class="stat-card" style="background: linear-gradient(135deg, #eef2ff, #e0e7ff); border: 1px solid #c7d2fe;">
                <div class="card-icon" style="background:#4f46e5; color:white;">💰</div>
                <div class="card-value" style="color:#3730a3;">₱${fmt(analytics.expectedRevenue)}</div>
                <div class="card-label">Expected Revenue</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #ecfdf5, #d1fae5); border: 1px solid #a7f3d0;">
                <div class="card-icon" style="background:#10b981; color:white;">✅</div>
                <div class="card-value" style="color:#065f46;">₱${fmt(analytics.totalAmountCollected)}</div>
                <div class="card-label">Total Collected (${analytics.paidCount} Paid)</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #fffbe6, #fef3c7); border: 1px solid #fde68a;">
                <div class="card-icon" style="background:#f59e0b; color:white;">⏳</div>
                <div class="card-value" style="color:#92400e;">₱${fmt(analytics.pendingAmount)}</div>
                <div class="card-label">Pending (${analytics.pendingCount} Review)</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #fff1f2, #ffe4e6); border: 1px solid #fecdd3;">
                <div class="card-icon" style="background:#f43f5e; color:white;">⚠️</div>
                <div class="card-value" style="color:#9f1239;">₱${fmt(analytics.outstandingBalance)}</div>
                <div class="card-label">Outstanding (${analytics.overdueCount} Overdue)</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #f8fafc, #f1f5f9); border: 1px solid #e2e8f0;">
                <div class="card-icon" style="background:#64748b; color:white;">📊</div>
                <div class="card-value" style="color:#1e293b;">${analytics.totalPayments}</div>
                <div class="card-label">Total Payments</div>
            </div>
        </div>

        <!-- 2. Controls & Actions Toolbar -->
        <div class="payment-card" style="margin-bottom:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <h3 style="margin:0; display:flex; align-items:center; gap:8px;">📊 User Payment Collection & Monitoring Ledger</h3>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button class="btn btn-success btn-sm" onclick="showRecordPaymentModal()">➕ Record Payment</button>
                    <button class="btn btn-outline btn-sm" onclick="exportPaymentReport()">📄 Export CSV Report</button>
                </div>
            </div>

            <!-- Filters -->
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:12px; background:var(--bg-secondary); padding:14px; border-radius:10px; margin-bottom:16px;">
                <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-secondary);">Search User / Member ID</label>
                    <input type="text" id="adminSearchInput" placeholder="Search name or ID..." onkeyup="filterMonitoringTable()" style="width:100%; padding:6px 10px; border-radius:6px; border:1px solid var(--border); font-size:0.85rem;">
                </div>
                <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-secondary);">Status Filter</label>
                    <select id="adminStatusFilter" onchange="filterMonitoringTable()" style="width:100%; padding:6px 10px; border-radius:6px; border:1px solid var(--border); font-size:0.85rem;">
                        <option value="all">All Statuses</option>
                        <option value="paid">Paid</option>
                        <option value="partial">Partial</option>
                        <option value="pending">Pending</option>
                        <option value="overdue">Overdue</option>
                        <option value="failed">Failed / Cancelled</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-secondary);">Payment Method</label>
                    <select id="adminMethodFilter" onchange="filterMonitoringTable()" style="width:100%; padding:6px 10px; border-radius:6px; border:1px solid var(--border); font-size:0.85rem;">
                        <option value="all">All Methods</option>
                        <option value="cash">Cash</option>
                        <option value="gcash">GCash (legacy records)</option>
                        <option value="other">Other in-office</option>
                    </select>
                </div>
            </div>

            <!-- 3. Payment Tracking Table -->
            <div class="table-scroll">
                <table class="table" id="monitoringTable">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Plan / Service</th>
                            <th>Total Due</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Due Date</th>
                            <th>Payment Date</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${monitoringList.length === 0 ? '<tr><td colspan="10" style="text-align:center;padding:30px;">No members found.</td></tr>' : ''}
                        ${monitoringList.map(m => {
                            const memberName = String(m.name ?? 'Unknown member');
                            const memberId = String(m.member_id ?? '—');
                            const memberStatus = String(m.status ?? 'Unknown');
                            const memberMethod = String(m.method ?? '—');
                            let badgeCls = 'badge-pending';
                            if (memberStatus === 'Paid') badgeCls = 'badge-active';
                            else if (memberStatus === 'Partial') badgeCls = 'badge-pending';
                            else if (memberStatus === 'Overdue') badgeCls = 'badge-inactive';
                            else if (memberStatus === 'Pending') badgeCls = 'badge-pending';

                            return `<tr data-name="${escapeHtml(memberName.toLowerCase())}" data-id="${escapeHtml(memberId.toLowerCase())}" data-status="${escapeHtml(memberStatus.toLowerCase())}" data-method="${escapeHtml(memberMethod.toLowerCase())}">
                                <td><strong>${escapeHtml(memberName)}</strong><br><small style="color:var(--text-secondary);">${escapeHtml(memberId)}</small></td>
                                <td>${m.plan_service}</td>
                                <td>₱${fmt(m.total_due)}</td>
                                <td style="color:var(--success);font-weight:600;">₱${fmt(m.paid)}</td>
                                <td style="color:${m.balance > 0 ? 'var(--danger)' : 'var(--success)'};font-weight:600;">₱${fmt(m.balance)}</td>
                                <td>${m.due_date || '—'}</td>
                                <td>${m.payment_date || '—'}</td>
                                <td><span class="badge" style="background:#e8f4fc;color:#1a5276;">${escapeHtml(memberMethod)}${m.method === 'OTHER' && m.method_details ? ` — ${escapeHtml(m.method_details)}` : ''}</span></td>
                                <td><span class="badge ${badgeCls}">${escapeHtml(memberStatus)}</span></td>
                                <td>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <button class="btn btn-primary btn-xs" onclick="viewUserPaymentProfile(${m.user_id})">🔎 Profile</button>
                                        <button class="btn btn-success btn-xs" onclick="showRecordPaymentModal(${m.user_id})">➕ Pay</button>
                                        <button class="btn btn-outline btn-xs" onclick="sendPaymentReminder(${m.user_id})">🔔 Remind</button>
                                    </div>
                                </td>
                            </tr>`;
                        }).join('')}
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. Transactions Verification & Audit List -->
        <div class="table-card" style="margin-top:24px;">
            <div class="table-header" style="display:flex; justify-content:space-between; align-items:center;">
                <h3>📋 Recent Payment Transactions & Verifications (${allPayments.length})</h3>
                <input type="text" placeholder="Search transactions..." onkeyup="filterTable(this)" style="padding:6px 12px; border:1px solid var(--border); border-radius:6px; font-size:0.9rem; min-width:200px;">
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>User Name</th>
                            <th>Month</th>
                            <th>Amount</th>
                            <th>Due Date</th>
                            <th>Payment Date</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${allPayments.length === 0 ? '<tr><td colspan="9" style="text-align:center;padding:30px;">No payment transactions recorded yet.</td></tr>' : ''}
                        ${allPayments.map(p => {
                            const payCode = p.payment_id_code || ('PAY-' + String(p.id).padStart(3, '0'));
                            let statusBadge = 'badge-pending';
                            if (p.status === 'paid' || p.status === 'verified') statusBadge = 'badge-active';
                            else if (p.status === 'pending' || p.status === 'processing') statusBadge = 'badge-pending';
                            else statusBadge = 'badge-inactive';

                            return `<tr>
                                <td><code>${payCode}</code></td>
                                <td><strong>${p.first_name || ''} ${p.last_name || ''}</strong><br><small>${p.member_id || ''}</small></td>
                                <td>${p.month_covered}</td>
                                <td><strong>₱${fmt(p.amount)}</strong></td>
                                <td>${p.due_date || '—'}</td>
                                <td>${p.payment_date || '—'}</td>
                                <td><span class="badge" style="background:#f4f2ed;color:#333;">${escapeHtml(getPaymentMethodLabel(p))}</span></td>
                                <td><span class="badge ${statusBadge}">${p.status.toUpperCase()}</span></td>
                                <td>
                                    <div style="display:flex; gap:4px; flex-wrap:wrap;">
                                        ${p.payment_method === 'gcash' && ['pending', 'processing'].includes(p.status) ? `
                                            <span class="badge badge-pending">Awaiting provider verification</span>
                                        ` : p.status === 'pending' || p.status === 'processing' ? `
                                            <button class="btn btn-success btn-xs" onclick="verifyPayment(${p.id},'verify')">✅ Confirm</button>
                                            <button class="btn btn-danger btn-xs" onclick="verifyPayment(${p.id},'reject')">❌ Reject</button>
                                        ` : ''}
                                        ${p.receipt_path ? `<a class="btn btn-primary btn-xs" href="${p.receipt_path}" target="_blank" rel="noopener noreferrer">📄 Receipt</a>` : ''}
                                    </div>
                                </td>
                            </tr>`;
                        }).join('')}
                    </tbody>
                </table>
            </div>
        </div>`;

        document.getElementById('pageContent').innerHTML = html;
    } catch (e) {
        console.error('Render Admin Payments Error:', e);
        document.getElementById('pageContent').innerHTML = '<div class="empty-state"><div class="empty-icon">⚠️</div><p>Failed to load payment tracking. Please try again.</p></div>';
    }
}

window.filterMonitoringTable = function() {
    const q = (document.getElementById('adminSearchInput')?.value || '').toLowerCase();
    const st = (document.getElementById('adminStatusFilter')?.value || 'all').toLowerCase();
    const mt = (document.getElementById('adminMethodFilter')?.value || 'all').toLowerCase();

    document.querySelectorAll('#monitoringTable tbody tr').forEach(tr => {
        const name = tr.dataset.name || '';
        const id = tr.dataset.id || '';
        const status = tr.dataset.status || '';
        const method = tr.dataset.method || '';

        const matchQ = !q || name.includes(q) || id.includes(q);
        const matchSt = st === 'all' || status === st;
        const matchMt = mt === 'all' || method.includes(mt);

        tr.style.display = (matchQ && matchSt && matchMt) ? '' : 'none';
    });
};

window.viewUserPaymentProfile = async function(userId) {
    try {
        const data = await api('api/get_payment_user_profile.php?user_id=' + userId);
        if (data.error) { toast(data.error, 'error'); return; }

        const u = data.user;
        function fmt(n) { return (parseFloat(n)||0).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2}); }

        let historyRows = '';
        if (data.payments_history && data.payments_history.length > 0) {
            data.payments_history.forEach(p => {
                const payCode = p.payment_id_code || ('PAY-' + String(p.id).padStart(3, '0'));
                historyRows += `<tr>
                    <td><code>${payCode}</code></td>
                    <td>${p.month_covered}</td>
                    <td>₱${fmt(p.amount)}</td>
                    <td>${p.payment_date || '—'}</td>
                    <td>${escapeHtml(getPaymentMethodLabel(p))}</td>
                    <td><span class="badge ${p.status==='paid'?'badge-active':'badge-pending'}">${p.status}</span></td>
                    <td>${p.receipt_path ? `<a href="${p.receipt_path}" target="_blank" rel="noopener noreferrer">View Receipt</a>` : '—'}</td>
                </tr>`;
            });
        } else {
            historyRows = `<tr><td colspan="7" style="text-align:center;padding:20px;color:#999;">No payment history recorded</td></tr>`;
        }

        let auditRows = '';
        if (data.audit_logs && data.audit_logs.length > 0) {
            data.audit_logs.forEach(l => {
                auditRows += `<tr><td><small>${l.created_at}</small></td><td><span class="badge">${l.event_type}</span></td><td><small>${l.description}</small></td></tr>`;
            });
        } else {
            auditRows = `<tr><td colspan="3" style="text-align:center;padding:14px;color:#999;">No audit logs for this user</td></tr>`;
        }

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `<div class="modal-box" style="max-width:850px; width:95%; max-height:90vh; overflow-y:auto; padding:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid var(--border); padding-bottom:12px;">
                <div>
                    <h3 style="margin:0;">User Payment Profile: ${u.name}</h3>
                    <div style="font-size:0.85rem; color:var(--text-secondary); margin-top:2px;">Member ID: <code>${u.member_id}</code> | Contact: ${u.contact || 'N/A'}</div>
                </div>
                <button class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').remove()">Close</button>
            </div>

            <!-- Financial Summary Cards -->
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:14px; margin-bottom:20px;">
                <div style="background:#eef2ff; border:1px solid #c7d2fe; padding:14px; border-radius:10px; text-align:center;">
                    <div style="font-size:0.8rem; color:#4338ca; font-weight:600;">Account Balance</div>
                    <div style="font-size:1.4rem; font-weight:800; color:#3730a3; margin-top:4px;">₱${fmt(data.account_balance)}</div>
                </div>
                <div style="background:#ecfdf5; border:1px solid #a7f3d0; padding:14px; border-radius:10px; text-align:center;">
                    <div style="font-size:0.8rem; color:#047857; font-weight:600;">Total Paid</div>
                    <div style="font-size:1.4rem; font-weight:800; color:#065f46; margin-top:4px;">₱${fmt(data.total_paid)}</div>
                </div>
                <div style="background:${data.outstanding > 0 ? '#fff1f2' : '#ecfdf5'}; border:1px solid ${data.outstanding > 0 ? '#fecdd3' : '#a7f3d0'}; padding:14px; border-radius:10px; text-align:center;">
                    <div style="font-size:0.8rem; color:${data.outstanding > 0 ? '#be123c' : '#047857'}; font-weight:600;">Outstanding</div>
                    <div style="font-size:1.4rem; font-weight:800; color:${data.outstanding > 0 ? '#9f1239' : '#065f46'}; margin-top:4px;">₱${fmt(data.outstanding)}</div>
                </div>
            </div>

            <!-- Payment History Table -->
            <div class="table-card" style="margin-bottom:20px;">
                <div class="table-header"><h3>📜 Payment History (${data.payments_history.length})</h3></div>
                <div class="table-scroll"><table><thead><tr><th>ID</th><th>Month</th><th>Amount</th><th>Date</th><th>Method</th><th>Status</th><th>Receipt</th></tr></thead><tbody>${historyRows}</tbody></table></div>
            </div>

            <!-- Payment Audit Trail -->
            <div class="table-card">
                <div class="table-header"><h3>🛡️ Payment Audit Logs</h3></div>
                <div class="table-scroll"><table><thead><tr><th>Date</th><th>Event</th><th>Description</th></tr></thead><tbody>${auditRows}</tbody></table></div>
            </div>

            <div style="margin-top:20px; text-align:right;">
                <button class="btn btn-outline" onclick="this.closest('.modal-overlay').remove()">Close</button>
            </div>
        </div>`;
        document.body.appendChild(overlay);
    } catch (e) {
        toast('Failed to load user payment profile', 'error');
        console.error(e);
    }
};

function countPaymentMonths(fromMonth, throughMonth) {
    if (!/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(fromMonth) || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(throughMonth) || fromMonth > throughMonth) {
        return 0;
    }

    const [fromYear, fromMonthNumber] = fromMonth.split('-').map(Number);
    const [throughYear, throughMonthNumber] = throughMonth.split('-').map(Number);

    return ((throughYear * 12) + throughMonthNumber) - ((fromYear * 12) + fromMonthNumber) + 1;
}

function formatMonthRanges(months) {
    const ranges = [];

    months.forEach(month => {
        const lastRange = ranges[ranges.length - 1];
        if (lastRange) {
            const [year, monthNumber] = lastRange.through.split('-').map(Number);
            const nextMonth = monthNumber === 12
                ? `${String(year + 1).padStart(4, '0')}-01`
                : `${String(year).padStart(4, '0')}-${String(monthNumber + 1).padStart(2, '0')}`;

            if (nextMonth === month) {
                lastRange.through = month;
                return;
            }
        }

        ranges.push({ from: month, through: month });
    });

    return ranges.map(range => range.from === range.through
        ? range.from
        : `${range.from} through ${range.through}`).join(', ');
}

window.showRecordPaymentModal = async function(preselectedUserId = null) {
    try {
        const [members, paymentSettings] = await Promise.all([
            api('api/get_members.php'),
            api('api/get_payment_settings.php')
        ]);
        if (!Array.isArray(members)) {
            throw new Error(members.error || 'Unable to load members.');
        }

        const monthlyFee = Number(paymentSettings?.monthly_fee);
        if (!Number.isFinite(monthlyFee) || monthlyFee <= 0) {
            throw new Error(paymentSettings?.error || 'The configured monthly fee is unavailable.');
        }

        const activeMembers = members.filter(m => m.role !== 'admin');

        let userOptions = activeMembers.map(m => `<option value="${escapeHtml(m.id)}" ${preselectedUserId == m.id ? 'selected' : ''}>${escapeHtml(m.first_name)} ${escapeHtml(m.last_name)} (${escapeHtml(m.member_id)})</option>`).join('');
        const currentMonth = new Date().toISOString().slice(0, 7);

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `<div class="modal-box" style="max-width:620px; width:95%; padding:24px;">
            <h3 style="margin-top:0; margin-bottom:16px;">💳 Record Payment (Admin)</h3>
            <form id="recordPaymentForm" onsubmit="submitAdminRecordPayment(event)">
                <div class="form-group">
                    <label>Select User</label>
                    <select id="recUserId" required>${userOptions || '<option value="">No members available</option>'}</select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>From month</label>
                        <input type="month" id="recMonthFrom" value="${currentMonth}" required>
                    </div>
                    <div class="form-group">
                        <label>Through month (inclusive)</label>
                        <input type="month" id="recMonthTo" value="${currentMonth}" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Total for uncovered months (₱)</label>
                    <input type="number" step="0.01" id="recAmount" value="${monthlyFee.toFixed(2)}" readonly required>
                    <small>₱${monthlyFee.toFixed(2)} per month. Existing payment months are skipped.</small>
                </div>
                <p id="recRangePreview" role="status" aria-live="polite" style="margin:0 0 16px;color:var(--text-secondary);"></p>
                <div class="form-row">
                    <div class="form-group">
                        <label>Payment Method</label>
                        <select id="recMethod" required>
                            <option value="cash">Cash (Face-to-Face / Office)</option>
                            <option value="other">Other in-office method</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select id="recStatus">
                            <option value="paid">Paid (Confirmed)</option>
                            <option value="pending">Pending Verification</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" id="recOtherMethodGroup" hidden>
                    <label for="recOtherMethod">Describe the in-office method</label>
                    <input type="text" id="recOtherMethod" maxlength="100" placeholder="e.g. Manager's check">
                </div>
                <div class="form-group">
                    <label>Payment Notes (Optional)</label>
                    <input type="text" id="recNotes" placeholder="e.g. Cash collected at main office">
                </div>
                <div class="form-group">
                    <label>Attach Payment Receipt (Optional Image)</label>
                    <input type="file" id="recReceipt" accept="image/*">
                </div>
                <p style="margin:0;color:var(--text-secondary);font-size:0.85rem;">Recorded by the signed-in manager automatically.</p>
                <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:20px;">
                    <button type="button" class="btn btn-outline" onclick="this.closest('.modal-overlay').remove()">Cancel</button>
                    <button type="submit" class="btn btn-success" id="recSubmitButton">💾 Record Payment</button>
                </div>
            </form>
        </div>`;
        document.body.appendChild(overlay);

        window.paymentRangeMonthlyFee = monthlyFee;
        window.paymentRangeExistingMonthsByUser = {};
        const paymentForm = overlay.querySelector('#recordPaymentForm');
        paymentForm.querySelector('#recUserId').addEventListener('change', window.updateAdminPaymentPreview);
        paymentForm.querySelector('#recMonthFrom').addEventListener('input', window.updateAdminPaymentPreview);
        paymentForm.querySelector('#recMonthTo').addEventListener('input', window.updateAdminPaymentPreview);
        paymentForm.querySelector('#recMethod').addEventListener('change', event => {
            const detailsGroup = paymentForm.querySelector('#recOtherMethodGroup');
            const detailsInput = paymentForm.querySelector('#recOtherMethod');
            const isOther = event.target.value === 'other';
            detailsGroup.hidden = !isOther;
            detailsInput.required = isOther;
        });

        await window.updateAdminPaymentPreview();
    } catch (e) {
        toast(e.message || 'Error opening record payment modal', 'error');
        console.error(e);
    }
};

window.updateAdminPaymentPreview = async function() {
    const userInput = document.getElementById('recUserId');
    const monthFromInput = document.getElementById('recMonthFrom');
    const monthToInput = document.getElementById('recMonthTo');
    const amountInput = document.getElementById('recAmount');
    const preview = document.getElementById('recRangePreview');
    const submitButton = document.getElementById('recSubmitButton');

    if (!userInput || !monthFromInput || !monthToInput || !amountInput || !preview || !submitButton) {
        return;
    }

    const userId = userInput.value;
    const monthFrom = monthFromInput.value;
    const monthTo = monthToInput.value;
    const totalMonths = countPaymentMonths(monthFrom, monthTo);

    if (!userId || totalMonths === 0) {
        amountInput.value = '0.00';
        preview.textContent = 'Choose a member and a valid inclusive month range.';
        submitButton.disabled = true;
        return;
    }

    window.paymentRangeExistingMonthsByUser = window.paymentRangeExistingMonthsByUser || {};
    if (!Object.prototype.hasOwnProperty.call(window.paymentRangeExistingMonthsByUser, userId)) {
        preview.textContent = 'Checking the member payment history…';
        submitButton.disabled = true;
        try {
            const payments = await api(`api/get_payments.php?user_id=${encodeURIComponent(userId)}`);
            if (!Array.isArray(payments)) {
                throw new Error(payments.error || 'Unable to load this member’s payment history.');
            }

            if (document.getElementById('recUserId')?.value !== userId) {
                window.updateAdminPaymentPreview();
                return;
            }

            window.paymentRangeExistingMonthsByUser[userId] = new Set(
                payments.map(payment => payment.month_covered).filter(month => typeof month === 'string')
            );
        } catch (error) {
            preview.textContent = error.message || 'Unable to load this member’s payment history.';
            submitButton.disabled = true;
            console.error(error);
            return;
        }
    }

    const existingMonths = window.paymentRangeExistingMonthsByUser[userId];
    const skippedMonths = Array.from(existingMonths)
        .filter(month => month >= monthFrom && month <= monthTo)
        .sort();
    const payableMonths = totalMonths - skippedMonths.length;
    const amount = payableMonths * window.paymentRangeMonthlyFee;
    amountInput.value = amount.toFixed(2);
    submitButton.disabled = payableMonths === 0;

    if (payableMonths === 0) {
        preview.textContent = `All selected months already have payment records: ${formatMonthRanges(skippedMonths)}.`;
        return;
    }

    const rangeDescription = monthFrom === monthTo
        ? monthFrom
        : `${monthFrom} through ${monthTo}`;
    const skippedDescription = skippedMonths.length
        ? ` Existing months skipped: ${formatMonthRanges(skippedMonths)}.`
        : '';
    preview.textContent = `Will record ${payableMonths} month(s) at ₱${window.paymentRangeMonthlyFee.toFixed(2)} each for ${rangeDescription}.${skippedDescription}`;
};

window.submitAdminRecordPayment = async function(e) {
    e.preventDefault();
    try {
        const userId = document.getElementById('recUserId').value;
        const amount = parseFloat(document.getElementById('recAmount').value);
        const monthFrom = document.getElementById('recMonthFrom').value;
        const monthTo = document.getElementById('recMonthTo').value;
        const paymentMethod = document.getElementById('recMethod').value;
        const paymentMethodDetails = document.getElementById('recOtherMethod').value;
        const status = document.getElementById('recStatus').value;
        const notes = document.getElementById('recNotes').value;
        const receiptFile = document.getElementById('recReceipt').files[0];
        const paymentDetails = {
            userId,
            amount,
            monthFrom,
            monthTo,
            paymentMethod,
            paymentMethodDetails,
            paymentMode: 'face_to_face',
            status,
            notes
        };

        let res;
        if (receiptFile) {
            const fd = new FormData();
            Object.entries(paymentDetails).forEach(([key, value]) => fd.append(key, value));
            fd.append('receipt', receiptFile);

            const r = await fetch('api/record_payment.php', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfTokenFromMeta() }, body: fd });
            res = await r.json();
            if (!r.ok) {
                const validationMessages = Object.values(res.errors || {}).flat();
                const firstValidationMessage = validationMessages.find(message => typeof message === 'string');
                res.message = firstValidationMessage || res.message || res.error || `Payment recording failed (HTTP ${r.status}).`;
            }
        } else {
            res = await api('api/record_payment.php', 'POST', paymentDetails);
        }

        if (res.success) {
            delete window.paymentRangeExistingMonthsByUser?.[userId];
            document.querySelector('.modal-overlay')?.remove();
            toast(res.message);
            renderAdminPayments();
        } else {
            toast(res.message || 'Payment recording failed', 'error');
        }
    } catch (err) {
        toast('Failed to save payment', 'error');
        console.error(err);
    }
};

window.sendPaymentReminder = async function(userId) {
    const res = await api('api/send_payment_reminder.php', 'POST', { userId });
    if (res.success) {
        toast(res.message);
    } else {
        toast(res.message || 'Failed to send reminder', 'error');
    }
};

window.verifyPayment = async function(id, action) {
    const res = await api('api/verify_payment.php', 'POST', { paymentId: id, action });
    if (res.success) {
        toast(res.message);
        renderAdminPayments();
    } else {
        toast(res.message || 'Action failed', 'error');
    }
};

window.exportPaymentReport = function() {
    window.location.href = 'api/export_payment_report.php';
};

window.viewPaymentReceipt = function(path) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal-box" style="max-width:500px; text-align:center; padding:20px;">
        <h4 style="margin-top:0;">📄 Payment Receipt Proof</h4>
        <img src="${path}" style="max-width:100%; max-height:400px; border-radius:10px; margin:14px 0; border:1px solid var(--border);">
        <div><button class="btn btn-outline" onclick="this.closest('.modal-overlay').remove()">Close</button></div>
    </div>`;
    document.body.appendChild(overlay);
};


async function renderMemberPolicies() {
    const d = await api('api/get_policies.php');
    document.getElementById('pageContent').innerHTML = `<div class="policy-card"><h3>📖 Membership Policies</h3><div class="policy-view" style="margin-top:16px;">${(d.policies || 'No policies available.').replace(/\n/g, '<br>')}</div></div>`;
}

// ============= PASSWORD VISIBILITY & AUTH TABS =============
window.togglePasswordVisibility = function(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';

    const eyeOpen = `<svg class="eye-icon eye-open" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>`;
    const eyeClosed = `<svg class="eye-icon eye-closed" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>`;

    btn.innerHTML = isPassword ? eyeClosed : eyeOpen;
    btn.setAttribute('title', isPassword ? 'Hide password' : 'Show password');
    btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    const len = input.value.length;
    input.setSelectionRange(len, len);
    input.focus();
};

window.switchAuthTab = function(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.tab === tab);
    });
    document.querySelectorAll('.auth-form').forEach(f => {
        f.classList.toggle('active-form', f.id === tab);
    });
    const formTabs = document.querySelector('.form-tabs');
    if (formTabs) {
        formTabs.style.display = (tab === 'forgotTab') ? 'none' : 'flex';
    }
};

window.openForgotPassword = function(e) {
    if (e) e.preventDefault();
    const loginAlert = document.getElementById('loginAlert');
    if (loginAlert) loginAlert.style.display = 'none';

    const forgotAlert = document.getElementById('forgotAlert');
    if (forgotAlert) { forgotAlert.style.display = 'none'; forgotAlert.textContent = ''; }

    const s1 = document.getElementById('forgotStep1');
    const s2 = document.getElementById('forgotStep2');
    if (s1) s1.style.display = 'block';
    if (s2) s2.style.display = 'none';

    document.getElementById('forgotSendOtpForm')?.reset();
    document.getElementById('forgotResetForm')?.reset();
    resetPasswordRequirements();

    switchAuthTab('forgotTab');
    setTimeout(() => {
        const gm = document.getElementById('forgotGmail');
        if (gm) gm.focus();
    }, 100);
};

function updatePasswordRequirements(pwd) {
    const reqLen = document.getElementById('req-len');
    const reqUpper = document.getElementById('req-upper');
    const reqLower = document.getElementById('req-lower');
    const reqNum = document.getElementById('req-num');
    const reqSym = document.getElementById('req-sym');

    const hasLen = (pwd || '').length >= 16;
    const hasUpper = /[A-Z]/.test(pwd || '');
    const hasLower = /[a-z]/.test(pwd || '');
    const hasNum = /[0-9]/.test(pwd || '');
    const hasSym = /[^A-Za-z0-9]/.test(pwd || '');

    function setReq(el, valid) {
        if (!el) return;
        el.classList.toggle('valid', valid);
        const icon = el.querySelector('.req-icon');
        if (icon) icon.innerHTML = valid ? '&#10003;' : '&bull;';
    }

    setReq(reqLen, hasLen);
    setReq(reqUpper, hasUpper);
    setReq(reqLower, hasLower);
    setReq(reqNum, hasNum);
    setReq(reqSym, hasSym);

    return hasLen && hasUpper && hasLower && hasNum && hasSym;
}

function resetPasswordRequirements() {
    ['req-len', 'req-upper', 'req-lower', 'req-num', 'req-sym'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.classList.remove('valid');
            const icon = el.querySelector('.req-icon');
            if (icon) icon.innerHTML = '&bull;';
        }
    });
    const hint = document.getElementById('forgotMatchHint');
    if (hint) { hint.textContent = ''; hint.style.color = ''; }
}

function showForgotAlert(msg, type = 'error') {
    const el = document.getElementById('forgotAlert');
    if (!el) return;
    el.className = `alert alert-${type}`;
    el.textContent = msg;
    el.style.display = 'block';
}

let forgotCooldownTimer = null;
function startForgotCooldown(seconds = 60) {
    const resendBtn = document.getElementById('forgotResendOtpBtn');
    if (!resendBtn) return;
    resendBtn.disabled = true;
    clearInterval(forgotCooldownTimer);
    let rem = seconds;
    resendBtn.textContent = `Resend (${rem}s)`;
    forgotCooldownTimer = setInterval(() => {
        rem--;
        if (rem <= 0) {
            clearInterval(forgotCooldownTimer);
            resendBtn.disabled = false;
            resendBtn.textContent = 'Resend Code';
        } else {
            resendBtn.textContent = `Resend (${rem}s)`;
        }
    }, 1000);
}

// ============= EVENT LISTENERS =============
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        switchAuthTab(btn.dataset.tab);
    });
});

// Forgot Password Step 1: Send OTP to Gmail
document.getElementById('forgotSendOtpForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const gmail = document.getElementById('forgotGmail').value.trim();
    if (!/^[^\s@]+@gmail\.com$/i.test(gmail)) {
        showForgotAlert('Please enter a valid Gmail address.', 'error');
        return;
    }

    const btn = document.getElementById('forgotSendOtpBtn');
    const btnText = btn?.querySelector('.btn-text');
    const btnLoader = btn?.querySelector('.btn-loader');
    if (btn) btn.disabled = true;
    if (btnText) btnText.style.display = 'none';
    if (btnLoader) btnLoader.style.display = 'inline-block';

    try {
        const res = await api('api/send_password_reset_otp.php', 'POST', { gmail });
        if (res.success) {
            showForgotAlert(res.message, 'success');
            document.getElementById('forgotStep1').style.display = 'none';
            document.getElementById('forgotStep2').style.display = 'block';
            if (res.masked_gmail) {
                document.getElementById('forgotOtpTargetHint').textContent = `A 6-digit code has been sent to ${res.masked_gmail}.`;
            }
            if (res.dev_otp) {
                document.getElementById('forgotOtp').value = res.dev_otp;
            }
            startForgotCooldown(60);
            setTimeout(() => document.getElementById('forgotOtp')?.focus(), 150);
            toast('Verification code sent!', 'success');
        } else {
            showForgotAlert(res.message || 'Could not send verification code.', 'error');
            toast(res.message || 'Failed to send verification code', 'error');
        }
    } catch (err) {
        showForgotAlert('Network or server error. Please try again.', 'error');
        toast('Error sending verification code', 'error');
    } finally {
        if (btn) btn.disabled = false;
        if (btnText) btnText.style.display = 'inline';
        if (btnLoader) btnLoader.style.display = 'none';
    }
});

// Forgot Password Resend OTP
document.getElementById('forgotResendOtpBtn')?.addEventListener('click', async () => {
    const gmail = document.getElementById('forgotGmail').value.trim();
    if (!gmail) return;
    const resendBtn = document.getElementById('forgotResendOtpBtn');
    if (resendBtn) {
        resendBtn.disabled = true;
        resendBtn.textContent = 'Sending...';
    }
    try {
        const res = await api('api/send_password_reset_otp.php', 'POST', { gmail });
        if (res.success) {
            showForgotAlert(res.message, 'success');
            if (res.dev_otp) {
                document.getElementById('forgotOtp').value = res.dev_otp;
            }
            toast('New verification code sent!', 'success');
            startForgotCooldown(60);
        } else {
            showForgotAlert(res.message || 'Could not resend code.', 'error');
            startForgotCooldown(15);
        }
    } catch (err) {
        showForgotAlert('Error resending code.', 'error');
        if (resendBtn) {
            resendBtn.disabled = false;
            resendBtn.textContent = 'Resend Code';
        }
    }
});

// Live password validation
document.getElementById('forgotNewPassword')?.addEventListener('input', e => {
    updatePasswordRequirements(e.target.value);
    checkPasswordMatch();
});

document.getElementById('forgotConfirmPassword')?.addEventListener('input', checkPasswordMatch);

function checkPasswordMatch() {
    const pwd = document.getElementById('forgotNewPassword')?.value || '';
    const confirm = document.getElementById('forgotConfirmPassword')?.value || '';
    const hint = document.getElementById('forgotMatchHint');
    if (!hint) return;
    if (!confirm) {
        hint.textContent = '';
        return;
    }
    if (pwd === confirm) {
        hint.textContent = '✓ Passwords match';
        hint.style.color = 'var(--success)';
    } else {
        hint.textContent = '✕ Passwords do not match';
        hint.style.color = 'var(--danger)';
    }
}

// Forgot Password Step 2: Reset Password
document.getElementById('forgotResetForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const otp = document.getElementById('forgotOtp').value.trim();
    const password = document.getElementById('forgotNewPassword').value;
    const confirmPassword = document.getElementById('forgotConfirmPassword').value;

    if (!/^\d{6}$/.test(otp)) {
        showForgotAlert('Please enter the 6-digit verification code.', 'error');
        return;
    }

    if (!updatePasswordRequirements(password)) {
        showForgotAlert('Password does not meet all security requirements.', 'error');
        return;
    }

    if (password !== confirmPassword) {
        showForgotAlert('Passwords do not match.', 'error');
        return;
    }

    const btn = document.getElementById('forgotSubmitBtn');
    const btnText = btn?.querySelector('.btn-text');
    const btnLoader = btn?.querySelector('.btn-loader');
    if (btn) btn.disabled = true;
    if (btnText) btnText.style.display = 'none';
    if (btnLoader) btnLoader.style.display = 'inline-block';

    try {
        const res = await api('api/reset_password.php', 'POST', { otp, password, confirmPassword });
        if (res.success) {
            showForgotAlert(res.message, 'success');
            toast('Password reset successfully!', 'success');
            setTimeout(() => {
                switchAuthTab('loginTab');
                if (res.username) {
                    const uField = document.getElementById('loginUsername');
                    if (uField) {
                        uField.value = res.username;
                    }
                }
                const pField = document.getElementById('loginPassword');
                if (pField) {
                    pField.value = '';
                    pField.focus();
                }
            }, 1800);
        } else {
            showForgotAlert(res.message || 'Password reset failed.', 'error');
            toast(res.message || 'Failed to reset password', 'error');
        }
    } catch (err) {
        showForgotAlert('An error occurred. Please try again.', 'error');
        toast('Error resetting password', 'error');
    } finally {
        if (btn) btn.disabled = false;
        if (btnText) btnText.style.display = 'inline';
        if (btnLoader) btnLoader.style.display = 'none';
    }
});
document.getElementById('loginFormElem')?.addEventListener('submit', async e => {
    e.preventDefault();
    const u = document.getElementById('loginUsername').value.trim();
    const p = document.getElementById('loginPassword').value;
    const btn = document.getElementById('loginBtn');
    if (btn) btn.disabled = true;
    const alertBox = document.getElementById('loginAlert');
    if (alertBox) alertBox.style.display = 'none';

    try {
        const loginResult = await handleLogin(u, p);
        if (loginResult === true) {
            toast('Welcome back!');
            showDashboard();
        } else if (loginResult === 'requires_2fa' || loginResult === 'requires_2fa_setup') {
            // Handled by 2FA modal
        } else {
            if (alertBox) {
                alertBox.textContent = window.lastLoginError || 'Invalid username or password';
                alertBox.style.display = 'block';
            }
            toast(window.lastLoginError || 'Login failed', 'error');
        }
    } finally {
        if (btn) btn.disabled = false;
    }
});

// Admin 2FA Form Submission
document.getElementById('admin2faForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const code = document.getElementById('admin2faCode').value.trim();
    const alertBox = document.getElementById('admin2faAlert');
    const submitBtn = document.getElementById('admin2faSubmitBtn');
    const btnText = submitBtn?.querySelector('.btn-text');
    const btnLoader = submitBtn?.querySelector('.btn-loader');

    if (alertBox) alertBox.style.display = 'none';
    if (submitBtn) submitBtn.disabled = true;
    if (btnText) btnText.style.display = 'none';
    if (btnLoader) btnLoader.style.display = 'inline-block';

    try {
        const res = await api('api/verify_admin_2fa.php', 'POST', { code });
        if (res.success) {
            updateCsrfToken(res.csrf_token);
            currentUser = { role: res.role, memberId: res.member_id, username: res.username };
            sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
            document.getElementById('admin2faModal').style.display = 'none';
            initInactivityTracker();
            toast('2FA Verified! Welcome Administrator.');
            showDashboard();
        } else {
            if (alertBox) {
                alertBox.textContent = res.message || 'Invalid 2FA verification code.';
                alertBox.style.display = 'block';
            }
            toast(res.message || '2FA verification failed', 'error');
            document.getElementById('admin2faCode')?.focus();
        }
    } catch (err) {
        if (alertBox) {
            alertBox.textContent = 'Server error verifying 2FA code. Please try again.';
            alertBox.style.display = 'block';
        }
    } finally {
        if (submitBtn) submitBtn.disabled = false;
        if (btnText) btnText.style.display = 'inline';
        if (btnLoader) btnLoader.style.display = 'none';
    }
});

// Admin 2FA Setup Activation Form Submission
document.getElementById('admin2faSetupForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const code = document.getElementById('admin2faSetupCode').value.trim();
    const alertBox = document.getElementById('admin2faSetupAlert');
    const submitBtn = document.getElementById('admin2faSetupSubmitBtn');
    const btnText = submitBtn?.querySelector('.btn-text');
    const btnLoader = submitBtn?.querySelector('.btn-loader');

    if (alertBox) alertBox.style.display = 'none';
    if (submitBtn) submitBtn.disabled = true;
    if (btnText) btnText.style.display = 'none';
    if (btnLoader) btnLoader.style.display = 'inline-block';

    try {
        const res = await api('api/verify_admin_2fa.php', 'POST', { code });
        if (res.success) {
            updateCsrfToken(res.csrf_token);
            currentUser = { role: res.role, memberId: res.member_id, username: res.username };
            sessionStorage.setItem('currentUser', JSON.stringify(currentUser));
            document.getElementById('admin2faSetupModal').style.display = 'none';
            initInactivityTracker();
            toast('2FA Successfully Activated! Welcome Administrator.');
            showDashboard();
        } else {
            if (alertBox) {
                alertBox.textContent = res.message || 'Invalid activation code. Ensure Authenticator clock is synced.';
                alertBox.style.display = 'block';
            }
            toast(res.message || '2FA activation failed', 'error');
            document.getElementById('admin2faSetupCode')?.focus();
        }
    } catch (err) {
        if (alertBox) {
            alertBox.textContent = 'Server error activating 2FA. Please try again.';
            alertBox.style.display = 'block';
        }
    } finally {
        if (submitBtn) submitBtn.disabled = false;
        if (btnText) btnText.style.display = 'inline';
        if (btnLoader) btnLoader.style.display = 'none';
    }
});

window.cancelAdmin2fa = function() {
    const m1 = document.getElementById('admin2faModal');
    const m2 = document.getElementById('admin2faSetupModal');
    if (m1) m1.style.display = 'none';
    if (m2) m2.style.display = 'none';
    window.pending2faUsername = null;
    switchAuthTab('loginTab');
};

window.copyTotpSecret = function() {
    if (window.currentTotpSecret) {
        navigator.clipboard.writeText(window.currentTotpSecret).then(() => {
            toast('Secret key copied to clipboard!');
        }).catch(() => {
            prompt('Copy this secret key:', window.currentTotpSecret);
        });
    }
};
document.getElementById('registerFormElem').addEventListener('submit', async e => {
    e.preventDefault();
    const cellphone = document.getElementById('regCellphone').value;
    if (!/^\d{11}$/.test(cellphone)) { toast('Cellphone must be 11 digits', 'error'); return; }

    // Validate terms agreement
    if (!document.getElementById('termsAgree').checked) { toast('You must agree to the Terms and Conditions', 'error'); return; }

    const gmail = document.getElementById('regGmail').value.trim();
    const password = document.getElementById('regPassword').value;
    const strongPassword = password.length >= 16 && /[A-Z]/.test(password) && /[a-z]/.test(password) && /[0-9]/.test(password) && /[^A-Za-z0-9]/.test(password);
    if (!/^[^\s@]+@gmail\.com$/i.test(gmail)) { toast('Enter a valid Gmail address', 'error'); return; }
    if (!strongPassword) { toast('Password must be 16+ characters with uppercase, lowercase, number, and symbol', 'error'); return; }
    if (!/^\d{6}$/.test(document.getElementById('regOtp').value.trim())) { toast('Enter the 6-digit Gmail OTP', 'error'); return; }

    const planHolderContact = document.getElementById('regPlanHolderContact').value || '';
    if (planHolderContact && !/^\d{11}$/.test(planHolderContact)) {
        toast("Plan Holder's Contact No. must be exactly 11 digits", 'error');
        return;
    }

    // Collect beneficiaries
    const beneficiaries = [];
    for (let i = 1; i <= 5; i++) {
        const fn = document.getElementById('b' + i + 'FirstName').value;
        const ln = document.getElementById('b' + i + 'LastName').value;
        const dob = document.getElementById('b' + i + 'Dob').value;
        if (fn && ln && dob) {
            const bCell = document.getElementById('b' + i + 'Cellphone').value || '';
            if (bCell && !/^\d{11}$/.test(bCell)) {
                toast(`Family Member #${i} contact must be exactly 11 digits`, 'error');
                return;
            }
            beneficiaries.push({
                firstName: fn,
                middleName: document.getElementById('b' + i + 'MiddleName').value || '',
                lastName: ln,
                cellphone: bCell,
                dateOfBirth: dob,
                relation: document.getElementById('b' + i + 'Relation').value || '',
                civilStatus: document.getElementById('b' + i + 'CivilStatus').value || ''
            });
        }
    }

    if (beneficiaries.length < 1) { toast('At least 1 family member is required', 'error'); return; }

    const readImage = file => new Promise((resolve, reject) => {
        if (!file || file.size > 5 * 1024 * 1024) { reject(new Error('Each image must be 5 MB or smaller')); return; }
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(new Error('Could not read image'));
        reader.readAsDataURL(file);
    });
    let validIdImage, residenceImage;
    try {
        validIdImage = await readImage(document.getElementById('regValidIdImage').files[0]);
        residenceImage = await readImage(document.getElementById('regResidenceImage').files[0]);
    } catch (err) {
        toast(err.message, 'error');
        return;
    }

    // Build full address from components
    const addrParts = [
        document.getElementById('regResPurok').value,
        document.getElementById('regResBarangay').value,
        document.getElementById('regResMunCity').value,
        document.getElementById('regResProvince').value
    ].filter(Boolean);

    const payload = {
        firstName: document.getElementById('regFirstName').value,
        middleName: document.getElementById('regMiddleName').value || '',
        lastName: document.getElementById('regLastName').value,
        nickname: document.getElementById('regNickname').value || '',
        sex: document.getElementById('regSex').value,
        civilStatus: document.getElementById('regCivilStatus').value,
        residencePurok: document.getElementById('regResPurok').value || '',
        residenceBarangay: document.getElementById('regResBarangay').value || '',
        residenceMunCity: document.getElementById('regResMunCity').value || '',
        residenceProvince: document.getElementById('regResProvince').value || '',
        username: document.getElementById('regUsername').value,
        password,
        gmail,
        otp: document.getElementById('regOtp').value.trim(),
        cellphone: cellphone,
        contact: cellphone,
        dateOfBirth: document.getElementById('regDob').value,
        birthPlacePurok: document.getElementById('regBpPurok').value || '',
        birthPlaceBarangay: document.getElementById('regBpBarangay').value || '',
        birthPlaceMunCity: document.getElementById('regBpMunCity').value || '',
        birthPlaceProvince: document.getElementById('regBpProvince').value || '',
        payorName: document.getElementById('regPayorName').value || '',
        religion: document.getElementById('regReligion').value || '',
        collectionAddress: [document.getElementById('regColPurok').value, document.getElementById('regColBarangay').value, document.getElementById('regColMunCity').value, document.getElementById('regColProvince').value].filter(Boolean).join(', '),
        occupation: document.getElementById('regOccupation').value || '',
        validIdType: document.getElementById('regValidIdType').value,
        validIdNo: document.getElementById('regValidId').value || '',
        validIdImage,
        residenceImage,
        planHolderContact: document.getElementById('regPlanHolderContact').value || '',
        beneficiaryContact: '',
        address: addrParts.join(', '),
        insuranceAvailDate: document.getElementById('regInsuranceDate').value,
        termsAccepted: document.getElementById('termsAgree').checked,
        beneficiaries: beneficiaries
    };

    try {
        const res = await api('api/register.php', 'POST', payload);
        const al = document.getElementById('regAlert');
        al.className = res.success ? 'alert alert-success' : 'alert alert-error';
        al.textContent = res.message; al.style.display = 'block';
        
        if (res.success) { 
            toast('Registration submitted for admin verification.');
            setTimeout(() => document.querySelector("[data-tab='loginTab']").click(), 1500);
        }
        else { toast(res.message || 'Registration failed', 'error'); }
    } catch (err) {
        console.error(err);
        toast('An error occurred during registration.', 'error');
    }
});

document.getElementById('sendOtpBtn').addEventListener('click', async () => {
    const button = document.getElementById('sendOtpBtn');
    const gmail = document.getElementById('regGmail').value.trim();
    if (!/^[^\s@]+@gmail\.com$/i.test(gmail)) { toast('Enter a valid Gmail address first', 'error'); return; }
    button.disabled = true;
    button.textContent = 'Sending...';
    try {
        const res = await api('api/send_registration_otp.php', 'POST', { gmail });
        if (res.success) {
            toast(res.message, 'success');
        } else {
            toast(res.message || 'OTP request failed', 'error');
        }
    } catch (e) {
        toast('Failed to send OTP code.', 'error');
    } finally {
        button.disabled = false;
        button.textContent = 'Send OTP';
    }
});

// Beneficiary accordion toggle
window.toggleBeneficiary = function (index) {
    const body = document.getElementById('bBody' + index);
    const toggle = document.getElementById('bToggle' + index);
    if (body.classList.contains('collapsed')) {
        body.classList.remove('collapsed');
        toggle.textContent = '▼';
    } else {
        body.classList.add('collapsed');
        toggle.textContent = '▶';
    }
};

// Terms checkbox - enable/disable submit button
const termsCheckbox = document.getElementById('termsAgree');
const regSubmitBtn = document.getElementById('regSubmitBtn');
if (termsCheckbox && regSubmitBtn) {
    termsCheckbox.addEventListener('change', () => {
        regSubmitBtn.disabled = !termsCheckbox.checked;
    });
}

// Auto-calculate age from date of birth
function calcAge(dobId, ageId) {
    const dobEl = document.getElementById(dobId);
    const ageEl = document.getElementById(ageId);
    if (dobEl && ageEl) {
        dobEl.addEventListener('change', () => {
            if (dobEl.value) {
                const dob = new Date(dobEl.value);
                const today = new Date();
                let age = today.getFullYear() - dob.getFullYear();
                const m = today.getMonth() - dob.getMonth();
                if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;
                ageEl.value = age >= 0 ? age : '';
            } else { ageEl.value = ''; }
        });
    }
}
calcAge('regDob', 'regAge');
for (let i = 1; i <= 5; i++) calcAge('b' + i + 'Dob', 'b' + i + 'Age');

// Set default insurance date to today
const insDateInput = document.getElementById('regInsuranceDate');
if (insDateInput) insDateInput.value = new Date().toISOString().split('T')[0];

// Sidebar open/close functions
function openSidebar() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('sidebarOverlay').classList.add('active');
}
function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('active');
}
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    if (sidebar.classList.contains('open')) closeSidebar();
    else openSidebar();
}
// Sidebar header toggle button
document.getElementById('sidebarToggle')?.addEventListener('click', closeSidebar);
// Overlay click to close sidebar
document.getElementById('sidebarOverlay')?.addEventListener('click', closeSidebar);

// Floating draggable menu button
(function initDraggableMenuBtn() {
    const btn = document.getElementById('mobileToggle');
    if (!btn) return;

    let isDragging = false;
    let hasDragged = false;
    let startX, startY, startLeft, startTop;
    const DRAG_THRESHOLD = 6;

    // Restore saved position
    const saved = localStorage.getItem('menuBtnPos');
    if (saved) {
        try {
            const pos = JSON.parse(saved);
            btn.style.bottom = 'auto';
            btn.style.right = 'auto';
            btn.style.left = Math.min(pos.left, window.innerWidth - 60) + 'px';
            btn.style.top = Math.min(pos.top, window.innerHeight - 60) + 'px';
        } catch (e) { }
    }

    function getPointer(e) {
        if (e.touches && e.touches.length) return { x: e.touches[0].clientX, y: e.touches[0].clientY };
        return { x: e.clientX, y: e.clientY };
    }

    function onStart(e) {
        const p = getPointer(e);
        startX = p.x;
        startY = p.y;
        const rect = btn.getBoundingClientRect();
        startLeft = rect.left;
        startTop = rect.top;
        isDragging = true;
        hasDragged = false;
        btn.classList.add('dragging');
        btn.style.transition = 'box-shadow 0.3s ease';
        e.preventDefault();
    }

    function onMove(e) {
        if (!isDragging) return;
        const p = getPointer(e);
        const dx = p.x - startX;
        const dy = p.y - startY;
        if (Math.abs(dx) > DRAG_THRESHOLD || Math.abs(dy) > DRAG_THRESHOLD) {
            hasDragged = true;
        }
        if (hasDragged) {
            let newLeft = startLeft + dx;
            let newTop = startTop + dy;
            // Clamp to viewport
            newLeft = Math.max(0, Math.min(newLeft, window.innerWidth - 60));
            newTop = Math.max(0, Math.min(newTop, window.innerHeight - 60));
            btn.style.bottom = 'auto';
            btn.style.right = 'auto';
            btn.style.left = newLeft + 'px';
            btn.style.top = newTop + 'px';
        }
        e.preventDefault();
    }

    function onEnd() {
        if (!isDragging) return;
        isDragging = false;
        btn.classList.remove('dragging');
        btn.style.transition = 'box-shadow 0.3s ease, transform 0.15s ease, left 0.3s ease, top 0.3s ease';

        if (hasDragged) {
            // Snap to nearest horizontal edge
            const rect = btn.getBoundingClientRect();
            const midX = window.innerWidth / 2;
            let finalLeft;
            if (rect.left + 28 < midX) {
                finalLeft = 16;
            } else {
                finalLeft = window.innerWidth - 72;
            }
            let finalTop = Math.max(16, Math.min(rect.top, window.innerHeight - 72));
            btn.style.left = finalLeft + 'px';
            btn.style.top = finalTop + 'px';

            // Save position
            localStorage.setItem('menuBtnPos', JSON.stringify({ left: finalLeft, top: finalTop }));

            // Reset transition after snap
            setTimeout(() => {
                btn.style.transition = 'box-shadow 0.3s ease, transform 0.15s ease';
            }, 300);
        } else {
            // It was a tap/click — toggle sidebar
            toggleSidebar();
        }
    }

    // Mouse events
    btn.addEventListener('mousedown', onStart);
    window.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onEnd);

    // Touch events
    btn.addEventListener('touchstart', onStart, { passive: false });
    window.addEventListener('touchmove', onMove, { passive: false });
    window.addEventListener('touchend', onEnd);
})();

// ============= AUTO-CAPITALIZE FIRST LETTER =============
// CSS text-transform:capitalize handles visual display, but the actual value
// stored still needs JS to ensure the submitted data is capitalized.
document.addEventListener('input', function(e) {
    const el = e.target;
    if (el.tagName !== 'INPUT') return;
    if (el.type === 'email' || el.type === 'password' || el.type === 'number' || el.type === 'date' || el.type === 'file' || el.type === 'hidden' || el.type === 'month') return;
    // Skip credential, code, and password fields (even when toggled to text via eye icon)
    if (el.dataset.passwordField === 'true' || el.id === 'loginUsername' || el.id === 'loginPassword' || el.id === 'regPassword' || el.id === 'forgotNewPassword' || el.id === 'forgotConfirmPassword' || el.id === 'regEmail' || el.id === 'regGmail' || el.id === 'forgotGmail' || el.id === 'regOtp' || el.id === 'forgotOtp') return;
    if (el.type === 'text' || el.type === 'tel') {
        const val = el.value;
        if (val.length > 0) {
            const pos = el.selectionStart;
            // Capitalize first letter of each word
            el.value = val.replace(/\b\w/g, c => c.toUpperCase());
            el.setSelectionRange(pos, pos);
        }
    }
});

// ============= INSTANT GUIDANCE & INPUT VALIDATION =============
function initInstantValidation() {
    function setFeedback(inputElem, isValid, message) {
        if (!inputElem) return;
        let hint = inputElem.parentElement?.querySelector('.live-validation-msg');
        if (!hint) {
            hint = document.createElement('small');
            hint.className = 'live-validation-msg';
            hint.style.cssText = 'display:block;margin-top:4px;font-size:0.8rem;font-weight:600;transition:all 0.2s;';
            inputElem.parentElement?.appendChild(hint);
        }
        if (!inputElem.value.trim()) {
            hint.style.display = 'none';
            inputElem.style.borderColor = '';
            return;
        }
        hint.style.display = 'block';
        if (isValid) {
            hint.textContent = '✓ ' + message;
            hint.style.color = '#16a34a';
            inputElem.style.borderColor = '#22c55e';
        } else {
            hint.textContent = '⚠️ ' + message;
            hint.style.color = '#dc2626';
            inputElem.style.borderColor = '#ef4444';
        }
    }

    // Cellphone validation (09XXXXXXXXX, 11 digits)
    const cellInput = document.getElementById('regCellphone');
    if (cellInput) {
        const validateCell = () => {
            const v = cellInput.value.trim();
            if (!v) { setFeedback(cellInput, false, ''); return; }
            if (!/^\d+$/.test(v)) setFeedback(cellInput, false, 'Cellphone must contain numbers only.');
            else if (!/^09/.test(v)) setFeedback(cellInput, false, 'Philippine mobile must start with 09 (e.g. 09171234567).');
            else if (v.length !== 11) setFeedback(cellInput, false, `Must be exactly 11 digits (current: ${v.length}/11).`);
            else setFeedback(cellInput, true, 'Valid 11-digit mobile number.');
        };
        cellInput.addEventListener('input', validateCell);
        cellInput.addEventListener('blur', validateCell);
    }

    // Gmail validation
    const gmailInput = document.getElementById('regGmail');
    if (gmailInput) {
        const validateGmail = () => {
            const v = gmailInput.value.trim();
            if (!v) { setFeedback(gmailInput, false, ''); return; }
            if (!/^[a-zA-Z0-9._%+-]+@gmail\.com$/i.test(v)) setFeedback(gmailInput, false, 'Must be a valid Gmail address ending in @gmail.com.');
            else setFeedback(gmailInput, true, 'Valid Gmail address.');
        };
        gmailInput.addEventListener('input', validateGmail);
        gmailInput.addEventListener('blur', validateGmail);
    }

    // OTP validation
    const otpInput = document.getElementById('regOtp');
    if (otpInput) {
        const validateOtp = () => {
            const v = otpInput.value.trim();
            if (!v) { setFeedback(otpInput, false, ''); return; }
            if (!/^\d{6}$/.test(v)) setFeedback(otpInput, false, `Enter 6-digit code (current: ${v.length}/6).`);
            else setFeedback(otpInput, true, '6-digit code format valid.');
        };
        otpInput.addEventListener('input', validateOtp);
    }

    // Date of Birth / Age validation (18+ for principal member)
    const dobInput = document.getElementById('regDob');
    if (dobInput) {
        const validateDob = () => {
            const v = dobInput.value;
            if (!v) { setFeedback(dobInput, false, ''); return; }
            const bDate = new Date(v);
            const now = new Date();
            let age = now.getFullYear() - bDate.getFullYear();
            const m = now.getMonth() - bDate.getMonth();
            if (m < 0 || (m === 0 && now.getDate() < bDate.getDate())) age--;
            if (isNaN(age) || age < 0) setFeedback(dobInput, false, 'Please enter a valid birth date.');
            else if (age < 18) setFeedback(dobInput, false, `Principal member must be at least 18 years old (current: ${age}).`);
            else setFeedback(dobInput, true, `Eligible principal member age: ${age} years old.`);
        };
        dobInput.addEventListener('change', validateDob);
        dobInput.addEventListener('blur', validateDob);
    }

    // Beneficiaries contacts
    for (let i = 1; i <= 5; i++) {
        const bCell = document.getElementById('b' + i + 'Cellphone');
        if (bCell) {
            const valBCell = () => {
                const v = bCell.value.trim();
                if (!v) { setFeedback(bCell, false, ''); return; }
                if (!/^\d+$/.test(v)) setFeedback(bCell, false, 'Must contain digits only.');
                else if (v.length !== 11) setFeedback(bCell, false, `Must be 11 digits (current: ${v.length}/11).`);
                else setFeedback(bCell, true, 'Valid 11-digit mobile number.');
            };
            bCell.addEventListener('input', valBCell);
            bCell.addEventListener('blur', valBCell);
        }
    }
}

// ============= INIT =============
const stored = sessionStorage.getItem('currentUser');
if (stored) { currentUser = JSON.parse(stored); showDashboard(); }

document.addEventListener('DOMContentLoaded', () => {
    const lg = document.getElementById('landingBenefitsGrid');
    if (lg && typeof renderServiceCards === 'function') {
        lg.innerHTML = renderServiceCards('unlocked', true);
    }
    initInstantValidation();
});
if (document.readyState === 'complete' || document.readyState === 'interactive') {
    initInstantValidation();
}
