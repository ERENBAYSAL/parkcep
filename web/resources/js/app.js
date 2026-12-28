import Alpine from 'alpinejs';
import { accountPage } from './account.js';
import { applicationsPage } from './applications.js';
import { blockedPlatesPage } from './blocked-plates.js';
import { campaignsPage } from './campaigns.js';
import { closuresPage } from './closures.js';
import {
    businessesPage,
    dashboardStats,
    postForm,
    recoveryCodes,
    themeSwitcher,
    twoFactorSetup,
    verifyEmail,
} from './components.js';
import { correctionTools } from './corrections.js';
import { customerDashboard, customerSubscriptions, customerVehicles, registerForm, verifyBanner } from './customer.js';
import { customerPickups, customerReservations, newReservation } from './customer-reservations.js';
import { businessSummary, feedbackBadge, feedbackPage, platformActivity, platformFeedback, platformOverview } from './feedback.js';
import { accountDeletion, accountSessions, notificationPreferences, profileForm } from './account-extra.js';
import { spotImport } from './spot-import.js';
import { platformSystemLog } from './system-log.js';
import { handoverTools } from './handover.js';
import { businessDashboard } from './dashboard.js';
import { gatePage } from './gate.js';
import { compose } from './lib.js';
import { lotDetail, lotsPage } from './lots.js';
import { notificationBell, notificationsPage } from './notifications.js';
import { businessAdmins } from './platform.js';
import { refundTools } from './refunds.js';
import { auditPage } from './audit.js';
import { registerPhone } from './phone.js';
import { registerPlate } from './plate.js';
import { qrScanTools } from './qr-scan.js';
import { reportsPage } from './reports.js';
import { reservationsPage } from './reservations.js';
import { staffPage } from './staff.js';
import { subscriptionsPage } from './subscriptions.js';
import { tariffsPage } from './tariffs.js';
import { enableLegalDialog, enableNavProgress, enableStackedTables, liveClock, registerUi } from './ui.js';

window.Alpine = Alpine;

registerUi(Alpine);
registerPhone(Alpine);
registerPlate(Alpine);
enableNavProgress();
enableStackedTables();
enableLegalDialog();

Alpine.data('themeSwitcher', themeSwitcher);
Alpine.data('liveClock', liveClock);
Alpine.data('notificationBell', notificationBell);
Alpine.data('notificationsPage', notificationsPage);
Alpine.data('accountPage', accountPage);
Alpine.data('businessesPage', businessesPage);
Alpine.data('businessAdmins', businessAdmins);
Alpine.data('dashboardStats', dashboardStats);
Alpine.data('businessDashboard', businessDashboard);
Alpine.data('lotsPage', lotsPage);
Alpine.data('lotDetail', lotDetail);
Alpine.data('tariffsPage', tariffsPage);
Alpine.data('reservationsPage', reservationsPage);

// Giriş-Çıkış: kapı işlemleri + tamamlanmış işlem düzeltme araçları. Liste her yenilendiğinde rozetler de yenilenir.
Alpine.data('gatePage', (perms) => {
    const base = gatePage(perms);
    const loadSessions = base.loadSessions;
    const openExit = base.openExit;
    const onLotChange = base.onLotChange;
    const doLookup = base.doLookup;
    const page = compose(base, correctionTools(), handoverTools(), qrScanTools());

    page.doLookup = async function () {
        await doLookup.call(this);

        if (this.lookup) this.fillFromLookup();
    };

    page.loadSessions = async function (pageNumber = 1) {
        await loadSessions.call(this, pageNumber);
        await this.loadCorrectionSummary();
    };

    // Çıkış penceresi her açılışta teslim formunu sıfırlar; otopark değişince teslim ayarı yenilenir.
    page.openExit = async function (session) {
        this.resetHandover();
        // Girişte kod verilmemişse teslim ancak kişi bilgisi ve gerekçeyle yapılabilir.
        this.ho.exception = this.handoverMode() !== 'off' && !session.has_pickup_code;
        await openExit.call(this, session);
        this.loadAuthorizedPickups(session);
    };

    page.onLotChange = async function () {
        await onLotChange.call(this);
        this.fillHandoverSettings();
    };

    return page;
});

// Abonelikler: satış/iptal + iade kuralı ve iade kayıtları. Otopark değişince iade verileri de yenilenir.
Alpine.data('subscriptionsPage', () => {
    const base = subscriptionsPage();
    const onLotChange = base.onLotChange;
    const page = compose(base, refundTools());

    page.onLotChange = async function () {
        await onLotChange.call(this);
        this.fillRefundSettings();
        await this.loadRefunds(1);
    };

    return page;
});

Alpine.data('applicationsPage', applicationsPage);
Alpine.data('blockedPlatesPage', blockedPlatesPage);
Alpine.data('campaignsPage', campaignsPage);
Alpine.data('closuresPage', closuresPage);
Alpine.data('staffPage', staffPage);
Alpine.data('reportsPage', reportsPage);
Alpine.data('auditPage', auditPage);
Alpine.data('registerForm', registerForm);
Alpine.data('verifyBanner', verifyBanner);
Alpine.data('customerDashboard', customerDashboard);
Alpine.data('customerVehicles', customerVehicles);
Alpine.data('customerSubscriptions', customerSubscriptions);
Alpine.data('customerReservations', customerReservations);
Alpine.data('newReservation', newReservation);
Alpine.data('customerPickups', customerPickups);
Alpine.data('feedbackBadge', feedbackBadge);
Alpine.data('feedbackPage', feedbackPage);
Alpine.data('platformFeedback', platformFeedback);
Alpine.data('platformOverview', platformOverview);
Alpine.data('platformActivity', platformActivity);
Alpine.data('businessSummary', businessSummary);
Alpine.data('profileForm', profileForm);
Alpine.data('accountSessions', accountSessions);
Alpine.data('accountDeletion', accountDeletion);
Alpine.data('notificationPreferences', notificationPreferences);
Alpine.data('spotImport', spotImport);
Alpine.data('platformSystemLog', platformSystemLog);
Alpine.data('twoFactorSetup', twoFactorSetup);
Alpine.data('recoveryCodes', recoveryCodes);
Alpine.data('verifyEmail', verifyEmail);

Alpine.data('activateForm', (email = '') =>
    postForm('/api/v1/auth/activate', { email, token: '', password: '', password_confirmation: '' }),
);
Alpine.data('forgotForm', () => postForm('/api/v1/auth/password/forgot', { email: '' }));
Alpine.data('resetForm', (email = '', token = '') =>
    postForm('/api/v1/auth/password/reset', { email, token, password: '', password_confirmation: '' }),
);

Alpine.start();
