@php
  // Show the language the admin would switch TO: EN -> AR, AR -> EN.
  $supported = \App\Http\Middleware\SetLocale::SUPPORTED;
  $current = in_array(app()->getLocale(), $supported, true) ? app()->getLocale() : 'en';
  $other = $current === 'en' ? 'ar' : 'en';
  $label = __('admin.language_switch_to', ['language' => __('admin.language_' . $other)]);
@endphp

{{-- Self-contained styles: the panel ships Filament's compiled CSS, so custom
     utilities from this view would not exist unless the project built a theme. --}}
<style>
  .clothes-locale-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid rgb(203 213 225);
    background: transparent;
    color: rgb(51 65 85);
    font-size: 0.7rem;
    font-weight: 600;
    line-height: 1;
    letter-spacing: 0.02em;
    cursor: pointer;
    transition: background-color 150ms ease, border-color 150ms ease;
  }

  .clothes-locale-toggle:hover {
    background-color: rgb(241 245 249);
    border-color: rgb(148 163 184);
  }

  .clothes-locale-toggle:focus-visible {
    outline: 2px solid rgb(147 51 234);
    outline-offset: 2px;
  }

  .dark .clothes-locale-toggle {
    border-color: rgba(255, 255, 255, 0.25);
    color: rgb(226 232 240);
  }

  .dark .clothes-locale-toggle:hover {
    background-color: rgba(255, 255, 255, 0.1);
  }
</style>

<form method="POST" action="{{ route('filament.admin.language', ['locale' => $other]) }}">
  @csrf
  <button
    type="submit"
    class="clothes-locale-toggle"
    title="{{ $label }}"
    aria-label="{{ $label }}"
  >{{ strtoupper($other) }}</button>
</form>
