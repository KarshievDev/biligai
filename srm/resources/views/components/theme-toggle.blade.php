@props(['class' => 'icon-btn'])
{{-- Yorug' → Qorong'u → Tizim. Ikonkalar CSS orqali html[data-theme-pref] ga qarab almashadi. --}}
<button type="button" class="{{ $class }}" data-theme-toggle title="Mavzu" aria-label="Mavzuni almashtirish">
    <span data-ico="light"><x-icon name="sun" size="17" /></span>
    <span data-ico="dark"><x-icon name="moon" size="17" /></span>
    <span data-ico="system"><x-icon name="monitor" size="17" /></span>
</button>
