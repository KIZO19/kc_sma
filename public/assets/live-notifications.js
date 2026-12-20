(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    const header = document.querySelector('.app-header[data-notifications-endpoint]');
    const messagesMenu = document.getElementById('messagesNotificationMenu');
    const eventsMenu = document.getElementById('eventsNotificationMenu');
    const messageBadge = document.getElementById('messagesNotificationBadge');
    const eventBadge = document.getElementById('eventsNotificationBadge');
    const toastRegion = document.getElementById('liveNotificationToasts');
    const soundToggle = document.getElementById('notificationSoundToggle');
    const phoneNotificationToggle = document.getElementById('phoneNotificationToggle');
    const phoneNotificationHelp = document.getElementById('phoneNotificationHelp');

    if (!header || !messagesMenu || !eventsMenu || !toastRegion || !messageBadge || !eventBadge) {
      return;
    }

    const endpoint = header.dataset.notificationsEndpoint;
    const baseUrl = header.dataset.notificationsBaseUrl;
    const notificationIcon = header.dataset.notificationsIcon;
    const vapidPublicKey = header.dataset.pushVapidPublicKey || '';
    const pushCsrfToken = header.dataset.pushCsrfToken || '';
    const canComposeMessages = header.dataset.canComposeMessages === '1';
    const soundStorageKey = 'adminkc_notification_sound';
    const phoneNotificationStorageKey = 'adminkc_phone_notifications';
    const knownNotificationIds = new Set();
    let hasInitialSnapshot = false;
    let lastRenderSignature = '';
    let audioContext = null;
    let isPolling = false;
    let pollingStopped = false;
    let pollTimer = null;
    const configuredPollInterval = Number(header.dataset.notificationsInterval);
    const pollInterval = Number.isFinite(configuredPollInterval) && configuredPollInterval >= 1000
      ? configuredPollInterval
      : 15000;
    const maxPollInterval = Math.max(pollInterval, 60000);
    let retryInterval = pollInterval;
    let soundEnabled = localStorage.getItem(soundStorageKey) !== 'false';
    let phoneNotificationsEnabled = localStorage.getItem(phoneNotificationStorageKey) === 'true';

    function setSoundEnabled(enabled) {
      soundEnabled = enabled;
      localStorage.setItem(soundStorageKey, enabled ? 'true' : 'false');
      if (soundToggle) {
        soundToggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        soundToggle.innerHTML = enabled
          ? '<i class="bi bi-volume-up-fill me-2" aria-hidden="true"></i>Bip sonore de la page activé'
          : '<i class="bi bi-volume-mute-fill me-2" aria-hidden="true"></i>Bip sonore de la page désactivé';
      }
    }

    async function unlockAudio() {
      const AudioContextClass = window.AudioContext || window.webkitAudioContext;
      if (!AudioContextClass) {
        return false;
      }
      try {
        if (!audioContext) {
          audioContext = new AudioContextClass();
        }
        if (audioContext.state === 'suspended') {
          await audioContext.resume();
        }
        return audioContext.state === 'running';
      } catch (error) {
        console.warn('Impossible d’activer le son des notifications :', error);
        return false;
      }
    }

    async function playNotificationSound() {
      if (!soundEnabled || phoneNotificationsEnabled || !audioContext) {
        return;
      }
      if (audioContext.state !== 'running' && !await unlockAudio()) {
        return;
      }

      const oscillator = audioContext.createOscillator();
      const gain = audioContext.createGain();
      const now = audioContext.currentTime;
      oscillator.type = 'sine';
      oscillator.frequency.setValueAtTime(880, now);
      gain.gain.setValueAtTime(0.0001, now);
      gain.gain.exponentialRampToValueAtTime(0.12, now + 0.015);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.18);
      oscillator.connect(gain);
      gain.connect(audioContext.destination);
      oscillator.start(now);
      oscillator.stop(now + 0.2);
    }

    function updatePhoneNotificationControl() {
      if (!phoneNotificationToggle || !phoneNotificationHelp) {
        return;
      }

      if (!('Notification' in window) || !('serviceWorker' in navigator)) {
        phoneNotificationToggle.disabled = true;
        phoneNotificationToggle.innerHTML = '<i class="bi bi-bell-slash me-2" aria-hidden="true"></i>Notifications push indisponibles';
        phoneNotificationHelp.textContent = 'Ce navigateur ne prend pas en charge les notifications push système.';
        return;
      }

      if (!('PushManager' in window)) {
        phoneNotificationToggle.disabled = true;
        phoneNotificationToggle.innerHTML = '<i class="bi bi-bell-slash me-2" aria-hidden="true"></i>Notifications push indisponibles';
        phoneNotificationHelp.textContent = 'Ce navigateur ne prend pas en charge les notifications push système.';
        return;
      }

      if (!vapidPublicKey) {
        phoneNotificationToggle.disabled = true;
        phoneNotificationToggle.setAttribute('aria-pressed', 'false');
        phoneNotificationToggle.innerHTML = '<i class="bi bi-bell-slash me-2" aria-hidden="true"></i>Notifications push non configurées';
        phoneNotificationHelp.textContent = 'L’administrateur doit configurer les clés VAPID du serveur.';
        return;
      }

      if (Notification.permission === 'denied') {
        phoneNotificationToggle.disabled = true;
        phoneNotificationToggle.setAttribute('aria-pressed', 'false');
        phoneNotificationToggle.innerHTML = '<i class="bi bi-bell-slash me-2" aria-hidden="true"></i>Notifications bloquées';
        phoneNotificationHelp.textContent = 'Autorisez les notifications de KC_SMA dans les réglages du navigateur ou du téléphone.';
        return;
      }

      const isEnabled = phoneNotificationsEnabled && Notification.permission === 'granted';
      phoneNotificationToggle.disabled = false;
      phoneNotificationToggle.setAttribute('aria-pressed', isEnabled ? 'true' : 'false');
      phoneNotificationToggle.innerHTML = isEnabled
        ? '<i class="bi bi-bell-fill me-2" aria-hidden="true"></i>Sonnerie système activée'
        : '<i class="bi bi-bell me-2" aria-hidden="true"></i>Utiliser la sonnerie du système';
      phoneNotificationHelp.textContent = isEnabled
        ? 'Le navigateur utilise le son de notification choisi dans les réglages de cet appareil.'
        : 'Autorisez les notifications système. Leur son se règle dans les paramètres de l’appareil ou du navigateur.';
    }

    function decodeApplicationServerKey(value) {
      const padding = '='.repeat((4 - value.length % 4) % 4);
      const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
      const raw = window.atob(base64);
      return Uint8Array.from(raw, character => character.charCodeAt(0));
    }

    async function updateServerSubscription(path, subscription) {
      const response = await fetch(baseUrl + path, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': pushCsrfToken
        },
        body: JSON.stringify(subscription)
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.error || 'Impossible de modifier l’abonnement push.');
      }
    }

    async function enableSystemPush() {
      if (!vapidPublicKey) {
        throw new Error('Les notifications push ne sont pas encore configurées sur le serveur.');
      }
      if (!('PushManager' in window) || !('serviceWorker' in navigator)) {
        throw new Error('Les notifications push ne sont pas prises en charge par ce navigateur.');
      }

      const registration = await navigator.serviceWorker.ready;
      let subscription = await registration.pushManager.getSubscription();
      if (!subscription) {
        subscription = await registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: decodeApplicationServerKey(vapidPublicKey)
        });
      }
      await updateServerSubscription('/notifications/pushSubscribe', subscription.toJSON());
      return subscription;
    }

    async function disableSystemPush() {
      if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return;
      }

      const registration = await navigator.serviceWorker.ready;
      const subscription = await registration.pushManager.getSubscription();
      if (!subscription) {
        return;
      }

      await updateServerSubscription('/notifications/pushUnsubscribe', {
        endpoint: subscription.endpoint
      });
      await subscription.unsubscribe();
    }

    function createElement(tag, className, text) {
      const element = document.createElement(tag);
      if (className) {
        element.className = className;
      }
      if (text !== undefined) {
        element.textContent = text;
      }
      return element;
    }

    function addDivider(container) {
      container.appendChild(createElement('div', 'dropdown-divider'));
    }

    function addSectionTitle(container, text) {
      container.appendChild(createElement('span', 'dropdown-item-text fw-bold', text));
      addDivider(container);
    }

    function addLink(container, href, iconClass, title, detail) {
      const link = createElement('a', 'dropdown-item text-wrap');
      link.href = href;
      const icon = createElement('i', 'me-2 ' + iconClass);
      icon.setAttribute('aria-hidden', 'true');
      link.appendChild(icon);
      if (title) {
        link.appendChild(createElement('strong', '', title));
      }
      if (detail) {
        link.appendChild(createElement('span', 'd-block ms-4 small text-muted', detail));
      }
      container.appendChild(link);
    }

    function formatDate(value, includeTime) {
      if (!value) {
        return '';
      }
      const date = new Date(String(value).replace(' ', 'T'));
      if (Number.isNaN(date.getTime())) {
        return '';
      }
      return new Intl.DateTimeFormat('fr-FR', includeTime
        ? { dateStyle: 'short', timeStyle: 'short' }
        : { dateStyle: 'short' }).format(date);
    }

    function setBadge(badge, count) {
      const safeCount = Math.max(0, Number(count) || 0);
      badge.textContent = safeCount > 99 ? '99+' : String(safeCount);
      badge.hidden = safeCount === 0;
    }

    function renderMessages(data) {
      messagesMenu.replaceChildren();
      let hasSection = false;

      if (data.messages.length) {
        addSectionTitle(messagesMenu, 'Nouveaux messages');
        data.messages.forEach(function (message) {
          addLink(
            messagesMenu,
            baseUrl + '/messages/open?id=' + encodeURIComponent(message.id),
            'bi bi-envelope-fill text-primary',
            message.title,
            ''
          );
        });
        hasSection = true;
      }

      if (data.directMessages.length) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Nouveaux messages privés');
        data.directMessages.forEach(function (message) {
          addLink(
            messagesMenu,
            baseUrl + '/messages/thread?id=' + encodeURIComponent(message.thread_id),
            'bi bi-chat-left-text-fill text-primary',
            message.subject || 'Nouveau message',
            ''
          );
        });
        hasSection = true;
      }

      if (data.pendingDerogations.length) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Demandes à valider');
        data.pendingDerogations.forEach(function (item) {
          const endDate = formatDate(item.date_fin, false);
          const detail = 'Demande de ' + (item.demandeur_nom || 'Autorité scolaire')
            + (endDate ? ' · jusqu’au ' + endDate : '');
          addLink(
            messagesMenu,
            baseUrl + '/derogations#derogation-' + encodeURIComponent(item.id),
            'bi bi-file-earmark-check text-warning',
            item.eleve_nom || 'Élève',
            detail
          );
        });
        hasSection = true;
      } else if (data.pendingDerogationCount !== null) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Demandes à valider');
        messagesMenu.appendChild(createElement('span', 'dropdown-item-text text-muted small', 'Aucune demande de dérogation à valider.'));
        hasSection = true;
      }

      if (data.schoolYearRequests.length) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Demandes de changement d’année scolaire');
        data.schoolYearRequests.forEach(function (item) {
          const date = formatDate(item.created_at, true);
          const detail = [
            item.annee_actuelle + ' → ' + item.annee_demandee,
            item.requester_name ? 'Par ' + item.requester_name : null,
            date
          ].filter(Boolean).join(' · ');
          addLink(
            messagesMenu,
            baseUrl + '/ecoles/requests',
            'bi bi-calendar2-week text-warning',
            item.nom_etablissement || 'Demande de changement d’année',
            detail
          );
        });
        hasSection = true;
      } else if (data.schoolYearRequestCount !== null) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Demandes de changement d’année scolaire');
        messagesMenu.appendChild(createElement('span', 'dropdown-item-text text-muted small', 'Aucune demande en attente.'));
        hasSection = true;
      }

      if (data.decisionMessages.length) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Décisions sur vos demandes');
        data.decisionMessages.forEach(function (item) {
          const approved = item.statut === 'Approuvee';
          const decision = approved ? 'demande approuvée' : 'demande refusée';
          const detail = 'Par ' + (item.validateur_nom || 'le comptable')
            + (item.commentaire ? ' · ' + item.commentaire : '');
          addLink(
            messagesMenu,
            baseUrl + '/derogations/open-message?id=' + encodeURIComponent(item.id),
            'bi ' + (approved ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger'),
            (item.eleve_nom || 'Élève') + ' : ' + decision,
            detail
          );
        });
        hasSection = true;
      } else if (data.decisionMessageCount !== null) {
        if (hasSection) addDivider(messagesMenu);
        addSectionTitle(messagesMenu, 'Décisions sur vos demandes');
        messagesMenu.appendChild(createElement('span', 'dropdown-item-text text-muted small', 'Aucune nouvelle décision sur vos demandes.'));
        hasSection = true;
      }

      if (!hasSection) {
        messagesMenu.appendChild(createElement('span', 'dropdown-item-text text-muted small', 'Aucun nouveau message.'));
      }

      addDivider(messagesMenu);
      if (canComposeMessages) {
        addLink(
          messagesMenu,
          baseUrl + '/messages?compose=1#compose-message',
          'bi bi-pencil-square text-primary',
          'Commencer une conversation',
          ''
        );
        addDivider(messagesMenu);
      }
      addLink(messagesMenu, baseUrl + '/messages', '', 'Ouvrir les messages', '');
      if (data.pendingDerogationCount !== null || data.decisionMessageCount !== null) {
        addDivider(messagesMenu);
        addLink(messagesMenu, baseUrl + '/derogations', '', 'Ouvrir les dérogations', '');
      }
      addDivider(messagesMenu);
      if (phoneNotificationToggle) {
        messagesMenu.appendChild(phoneNotificationToggle);
        if (phoneNotificationHelp) {
          messagesMenu.appendChild(phoneNotificationHelp);
        }
        addDivider(messagesMenu);
      }
      messagesMenu.appendChild(soundToggle);
    }

    function renderEvents(events) {
      eventsMenu.replaceChildren();
      eventsMenu.appendChild(createElement('span', 'dropdown-item-text fw-bold', 'Notifications d’événements'));
      addDivider(eventsMenu);

      if (events.length) {
        events.forEach(function (event) {
          const date = formatDate(event.date_debut, true);
          const detail = [date, event.lieu].filter(Boolean).join(' · ');
          addLink(
            eventsMenu,
            baseUrl + '/evenements/open-notification?id=' + encodeURIComponent(event.id),
            'bi bi-calendar-event text-primary',
            event.titre,
            detail
          );
        });
      } else {
        eventsMenu.appendChild(createElement('span', 'dropdown-item-text text-muted small', 'Aucune notification pour le moment.'));
      }

      addDivider(eventsMenu);
      addLink(eventsMenu, baseUrl + '/evenements', '', 'Voir les événements', '');
    }

    function notificationItems(data) {
      const items = [];
      data.messages.forEach(item => items.push({
        id: 'message-' + item.id,
        title: item.title,
        body: item.body,
        href: baseUrl + '/messages/open?id=' + encodeURIComponent(item.id)
      }));
      data.directMessages.forEach(item => items.push({
        id: 'direct-message-' + item.id,
        title: item.subject || 'Nouveau message',
        body: [item.sender_name, item.body].filter(Boolean).join(' · '),
        href: baseUrl + '/messages/thread?id=' + encodeURIComponent(item.thread_id)
      }));
      data.pendingDerogations.forEach(item => items.push({
        id: 'derogation-' + item.id,
        title: 'Nouvelle demande de dérogation',
        body: [
          item.eleve_nom,
          item.demandeur_nom ? 'Demande de ' + item.demandeur_nom : null,
          item.date_fin ? 'Jusqu’au ' + formatDate(item.date_fin, false) : null,
          item.motif
        ].filter(Boolean).join(' · ') || 'Une demande attend votre validation.',
        href: baseUrl + '/derogations#derogation-' + encodeURIComponent(item.id)
      }));
      data.schoolYearRequests.forEach(item => items.push({
        id: 'school-year-request-' + item.id,
        title: 'Demande de changement d’année scolaire',
        body: [
          item.nom_etablissement,
          item.annee_actuelle + ' → ' + item.annee_demandee,
          item.requester_name ? 'Par ' + item.requester_name : null
        ].filter(Boolean).join(' · '),
        href: baseUrl + '/ecoles/requests'
      }));
      data.decisionMessages.forEach(item => items.push({
        id: 'decision-' + item.id,
        title: 'Décision sur une dérogation',
        body: item.eleve_nom || '',
        href: baseUrl + '/derogations/open-message?id=' + encodeURIComponent(item.id)
      }));
      data.events.filter(item => Number(item.is_read) === 0).forEach(item => items.push({
        id: 'event-' + item.id,
        title: item.titre,
        body: 'Nouvel événement' + (item.date_debut ? ' · ' + formatDate(item.date_debut, true) : ''),
        href: baseUrl + '/evenements/open-notification?id=' + encodeURIComponent(item.id)
      }));
      return items;
    }

    function showToast(item) {
      const toast = createElement('div', 'alert alert-primary alert-dismissible live-notification-toast mb-0');
      toast.setAttribute('role', 'status');
      const link = createElement('a', 'text-reset text-decoration-none');
      link.href = item.href;
      link.appendChild(createElement('strong', 'd-block', item.title || 'Nouvelle notification'));
      if (item.body) {
        link.appendChild(createElement('span', 'small', item.body));
      }
      toast.appendChild(link);
      const close = createElement('button', 'btn-close');
      close.type = 'button';
      close.setAttribute('aria-label', 'Fermer');
      close.addEventListener('click', function () {
        toast.remove();
      });
      toast.appendChild(close);
      toastRegion.appendChild(toast);
      window.setTimeout(function () {
        toast.remove();
      }, 8000);
    }

    function updateNotifications(data) {
      const items = notificationItems(data);
      const currentIds = new Set(items.map(item => item.id));
      if (hasInitialSnapshot) {
        items.forEach(function (item) {
          if (!knownNotificationIds.has(item.id)) {
            showToast(item);
            void playNotificationSound();
          }
        });
      }
      currentIds.forEach(id => knownNotificationIds.add(id));
      while (knownNotificationIds.size > 500) {
        knownNotificationIds.delete(knownNotificationIds.values().next().value);
      }
      hasInitialSnapshot = true;

      const totalMessages = Number(data.messageCount || 0)
        + Number(data.directMessageCount || 0)
        + Number(data.pendingDerogationCount || 0)
        + Number(data.schoolYearRequestCount || 0)
        + Number(data.decisionMessageCount || 0);
      const signature = JSON.stringify(data);
      if (signature !== lastRenderSignature) {
        setBadge(messageBadge, totalMessages);
        setBadge(eventBadge, data.eventCount);
        renderMessages(data);
        renderEvents(data.events);
        lastRenderSignature = signature;
      }
    }

    function schedulePoll(delay = retryInterval) {
      if (pollTimer !== null) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
      }
      if (pollingStopped || document.visibilityState !== 'visible') {
        return;
      }
      pollTimer = window.setTimeout(function () {
        pollTimer = null;
        pollNotifications();
      }, delay);
    }

    async function pollNotifications() {
      if (isPolling || pollingStopped || document.visibilityState !== 'visible') {
        return;
      }
      isPolling = true;
      let succeeded = false;
      try {
        const response = await fetch(endpoint, {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
          cache: 'no-store'
        });
        if (response.status === 401) {
          pollingStopped = true;
          return;
        }
        if (response.redirected || !(response.headers.get('content-type') || '').includes('application/json')) {
          pollingStopped = true;
          return;
        }
        if (!response.ok) {
          throw new Error('Notification polling returned HTTP ' + response.status);
        }
        const data = await response.json();
        updateNotifications(data);
        succeeded = true;
      } catch (error) {
        console.error('Échec de la mise à jour des notifications :', error);
      } finally {
        isPolling = false;
        retryInterval = succeeded
          ? pollInterval
          : Math.min(retryInterval * 2, maxPollInterval);
        schedulePoll();
      }
    }

    if (soundToggle) {
      setSoundEnabled(soundEnabled);
      soundToggle.addEventListener('click', async function () {
        await unlockAudio();
        setSoundEnabled(!soundEnabled);
        if (soundEnabled) {
          await playNotificationSound();
        }
      });
    }

    if (phoneNotificationToggle) {
      updatePhoneNotificationControl();
      phoneNotificationToggle.addEventListener('click', async function () {
        if (!('Notification' in window)) {
          updatePhoneNotificationControl();
          return;
        }

        try {
          if (Notification.permission !== 'granted') {
            const permission = await Notification.requestPermission();
            phoneNotificationsEnabled = permission === 'granted';
          } else {
            phoneNotificationsEnabled = !phoneNotificationsEnabled;
          }
          if (phoneNotificationsEnabled) {
            await enableSystemPush();
          } else {
            await disableSystemPush();
          }
          localStorage.setItem(phoneNotificationStorageKey, phoneNotificationsEnabled ? 'true' : 'false');
          updatePhoneNotificationControl();
        } catch (error) {
          console.error('Impossible de modifier l’autorisation des notifications :', error);
          phoneNotificationsEnabled = false;
          localStorage.setItem(phoneNotificationStorageKey, 'false');
          updatePhoneNotificationControl();
          phoneNotificationHelp.textContent = error.message || 'Impossible de configurer les notifications système.';
        }
      });

      if (phoneNotificationsEnabled && Notification.permission === 'granted') {
        void enableSystemPush().catch(function (error) {
          console.error('Impossible de rétablir l’abonnement aux notifications push :', error);
          phoneNotificationsEnabled = false;
          localStorage.setItem(phoneNotificationStorageKey, 'false');
          updatePhoneNotificationControl();
          phoneNotificationHelp.textContent = error.message || 'Impossible de rétablir les notifications système.';
        });
      }
    }

    document.addEventListener('pointerdown', function () {
      void unlockAudio();
    }, { once: true });
    document.addEventListener('keydown', function () {
      void unlockAudio();
    }, { once: true });
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') {
        schedulePoll(0);
      } else if (pollTimer !== null) {
        window.clearTimeout(pollTimer);
        pollTimer = null;
      }
    });

    pollNotifications();
  });
})();
