/**
 * Point d'entrée JavaScript.
 *
 * Module ES2024. Aucun script inline n'est autorisé (CLAUDE.md), et la CSP le
 * bloquerait de toute façon.
 */

import { initKeyRegeneration } from './keys.js';
import { initDisplayPreferences } from './display-prefs.js';
import { initTheme } from './theme.js';
import { applyDataDrivenStyles, initColorSync, initConfirmations, initDropdowns, initSearchShortcut, initSecrets, initSidebar, initSidebarCollapse } from './ui.js';
import { initDashboard } from './dashboard.js';
import { initForum } from './forum.js';
import { initCommentVotes, initNfoModal, initTorrents } from './torrents.js';
import { initRankings } from './rankings.js';
import { initUpload } from './upload.js';
import { initTmdbPanel } from './torrent-edit.js';
import { initGlobalChat } from './global-chat.js';
import { initTrackerStatus } from './tracker-status.js';
import { initAutocomplete } from './autocomplete.js';
import { initTruncationTooltips } from './truncation.js';
import { initMediaUploads } from './media-upload.js';
import { initTeamOwner } from './team-owner.js';
import { initCredentialStrength } from './credential-strength.js';
import { initCredentialGenerator } from './registration-credentials.js';
import { initLiveErrors } from './live-errors.js';
import { initQuickHelp, initShortcutNav } from './quick-actions.js';
import { initDonationModal } from './donation.js';
import { initNotificationMarks } from './notifications.js';

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initKeyRegeneration();
    initDisplayPreferences();
    applyDataDrivenStyles();
    initDropdowns();
    initConfirmations();
    initSidebar();
    initSidebarCollapse();
    initSearchShortcut();
    initSecrets();
    initColorSync();
    initDashboard();
    initForum();
    initTorrents();
    initNfoModal();
    initCommentVotes();
    initRankings();
    initUpload();
    initTmdbPanel();
    initGlobalChat();
    initTrackerStatus();
    initAutocomplete();
    initTruncationTooltips();
    initMediaUploads();
    initTeamOwner();
    initCredentialStrength();
    initCredentialGenerator();
    initLiveErrors();
    initQuickHelp();
    initShortcutNav();
    initDonationModal();
    initNotificationMarks();
});
