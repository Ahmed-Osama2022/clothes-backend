{{--
  Browser (desktop) notifications for admins.

  Rendered at PanelsRenderHook::BODY_END. It polls the panel's own feed endpoint
  and raises a native Notification for rows that arrived after the page loaded,
  so a new order or sign-up reaches the admin even when the panel tab is in the
  background. Filament's bell remains the place to read history.

  The polling half is booted once (window flag) because the panel is an SPA and
  scripts re-run on navigation; the button half is re-bound every time because
  navigation replaces the topbar DOM.
--}}
@auth
  <script>
    (() => {
      const feedUrl = @json(route('filament.admin.notifications.feed'));
      const seenKey = @json('clothes-admin-alert-seen:' . auth()->id());
      const primedKey = seenKey + ':primed';
      const pollMs = 15000;

      const supportsNotifications = 'Notification' in window && window.isSecureContext;

      // --- Permission button -------------------------------------------------
      // Re-bound on every navigation; it disappears once a choice is stored.
      const button = document.querySelector('[data-clothes-alert-permission]');

      if (button && supportsNotifications) {
        button.hidden = Notification.permission !== 'default';

        button.addEventListener('click', async () => {
          const permission = await Notification.requestPermission();

          if (permission === 'granted') {
            new Notification(@json(__('admin.notifications.desktop_enabled_title')), {
              body: @json(__('admin.notifications.desktop_enabled_body')),
            });
          }

          button.hidden = true;
        });
      }

      // --- Feed polling ------------------------------------------------------
      if (window.__clothesAdminAlertsBooted) {
        return;
      }

      window.__clothesAdminAlertsBooted = true;

      // Ids already shown (or present before this page load), capped so
      // localStorage never grows without bound.
      const seen = new Set(JSON.parse(localStorage.getItem(seenKey) || '[]'));

      const remember = (ids) => {
        ids.forEach((id) => seen.add(id));

        const trimmed = [...seen].slice(-100);
        seen.clear();
        trimmed.forEach((id) => seen.add(id));
        localStorage.setItem(seenKey, JSON.stringify(trimmed));
      };

      const toast = (item) => {
        if (!supportsNotifications || Notification.permission !== 'granted') {
          return;
        }

        // The OS replaces a notification carrying the same tag, so repeated
        // polls never stack duplicates.
        const native = new Notification(item.title, {
          body: item.body,
          tag: item.id,
        });

        native.onclick = () => {
          window.focus();

          if (item.url) {
            window.location.assign(item.url);
          }

          native.close();
        };
      };

      const poll = async () => {
        try {
          const response = await fetch(feedUrl, {
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
          });

          if (!response.ok) {
            return;
          }

          const payload = await response.json();
          const items = payload.data || [];

          // The first poll only seeds the seen list, so loading the panel does
          // not replay every unread alert as a popup.
          if (sessionStorage.getItem(primedKey) === '1') {
            // Newest first from the API; toast oldest first so they stack in
            // the order events happened.
            items
              .filter((item) => !seen.has(item.id))
              .reverse()
              .forEach(toast);
          }

          remember(items.map((item) => item.id));
          sessionStorage.setItem(primedKey, '1');
        } catch (error) {
          // Offline or a slow request: the next tick retries.
        }
      };

      poll();
      setInterval(poll, pollMs);

      // Coming back to the tab should not wait for the next tick.
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          poll();
        }
      });
    })();
  </script>
@endauth
