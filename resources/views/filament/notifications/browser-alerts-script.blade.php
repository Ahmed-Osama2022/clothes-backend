@php
  // Same private channel Filament's bell uses: "App.Models.User.{id}".
  $alertUser = auth()->user();
  $alertChannel = $alertUser
    ? str_replace('\\', '.', $alertUser::class) . '.' . $alertUser->getKey()
    : null;
@endphp

{{--
  Browser (desktop) notifications for admins — event-driven, no polling.

  Rendered at PanelsRenderHook::BODY_END. Filament's layout boots `window.Echo`
  from config('filament.broadcasting.echo') and fires the `EchoLoaded` event, so
  usually `window.Echo` already exists when this runs.

  This script subscribes to the signed-in admin's private channel and listens for
  `.admin-alert`, the event AdminNotifier broadcasts together with the database
  notification. There is no timer and no fetch: a toast appears only when a
  customer actually places an order or registers. The bell beside it refreshes
  from Filament's own `.database-notifications.sent` broadcast.

  The topbar button (filament/topbar/browser-alerts-button.blade.php) asks for the
  permission, because browsers only prompt after a user gesture.
--}}
@if ($alertChannel)
  <script>
    (() => {
      const channelName = @json($alertChannel);

      const supportsNotifications = 'Notification' in window && window.isSecureContext;

      // --- Permission button -------------------------------------------------
      // Navigation replaces the topbar DOM, so this is re-bound on every page.
      const button = document.querySelector('[data-clothes-alert-permission]');

      if (button) {
        button.hidden = !supportsNotifications || Notification.permission !== 'default';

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

      // --- Live alerts -------------------------------------------------------
      const toast = (payload) => {
        if (!supportsNotifications || Notification.permission !== 'granted') {
          return;
        }

        const notification = new Notification(payload.title || '', {
          body: payload.body || '',
          // Stable per record: a replayed broadcast replaces the existing toast
          // instead of stacking a duplicate, while different events stack.
          tag: [payload.type, payload.meta?.orderId ?? payload.meta?.userId ?? payload.url].join(':'),
        });

        notification.onclick = () => {
          window.focus();

          if (payload.url) {
            window.location.assign(payload.url);
          }

          notification.close();
        };
      };

      // Subscribed once per page load (the panel is an SPA, so this script is
      // re-executed after every navigation and must not double-subscribe).
      const subscribe = () => {
        if (!window.Echo || window.__clothesAdminAlertsSubscribed) {
          return;
        }

        window.__clothesAdminAlertsSubscribed = true;

        // Leading dot = the custom name set by AdminAlertBroadcast::broadcastAs().
        window.Echo.private(channelName).listen('.admin-alert', toast);
      };

      subscribe();

      // Filament dispatches EchoLoaded right after creating window.Echo; keep
      // the listener for the case where this hook runs first.
      window.addEventListener('EchoLoaded', subscribe);
    })();
  </script>
@endif
