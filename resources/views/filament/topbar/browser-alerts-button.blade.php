{{--
  "Enable desktop alerts" button for the topbar.

  Rendered at PanelsRenderHook::USER_MENU_BEFORE, right beside the notification
  bell and the language circle. Browsers only show the permission prompt after a
  user gesture, so this is a button rather than an automatic prompt; the script
  in browser-alerts-script.blade.php hides it as soon as a choice is made (and
  keeps it hidden when the browser cannot do notifications at all).
--}}
<button
  type="button"
  data-clothes-alert-permission
  class="clothes-alert-permission"
  title="{{ __('admin.notifications.enable_desktop') }}"
  aria-label="{{ __('admin.notifications.enable_desktop') }}"
  hidden
>
  {{-- Inline SVG: the panel disables Blade icon components (DisableBladeIconComponents).
       A desktop icon, deliberately not a second bell: the bell beside it is the inbox. --}}
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25" />
  </svg>
</button>

<style>
  .clothes-alert-permission {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid rgb(203 213 225);
    background: transparent;
    color: rgb(51 65 85);
    cursor: pointer;
    transition: background-color 150ms ease, border-color 150ms ease;
  }

  .clothes-alert-permission[hidden] {
    display: none;
  }

  .clothes-alert-permission:hover {
    background-color: rgb(241 245 249);
    border-color: rgb(148 163 184);
  }

  .clothes-alert-permission:focus-visible {
    outline: 2px solid rgb(147 51 234);
    outline-offset: 2px;
  }

  .clothes-alert-permission svg {
    width: 1rem;
    height: 1rem;
  }

  .dark .clothes-alert-permission {
    border-color: rgba(255, 255, 255, 0.25);
    color: rgb(226 232 240);
  }
</style>
