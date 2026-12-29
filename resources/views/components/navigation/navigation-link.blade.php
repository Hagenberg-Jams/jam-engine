@php
    /** @var \Hyde\Framework\Features\Navigation\NavigationItem $item */
    $url = (string) $item;
    // An absolute URL from the root of the site. On a nested page Hyde gives a relative one, such as "../2025".
    $url = '/' . ltrim((string) preg_replace('#^(\.\./)+#', '', $url), '/');
    $isActive = $item->isActive();
    // A project page belongs to its year: the year is marked there too, as the section the visitor is in.
    $isSection = !$isActive && preg_match('#^(\d{4})/#', (string) \Hyde\Hyde::currentRouteKey(), $currentYear) === 1
        && trim($item->getLabel()) === $currentYear[1];
@endphp

<a href="{{ $url }}"
   class="block my-2 md:my-0 md:inline-block py-1 text-gray-700 hover:text-gray-900 dark:text-gray-100 {{ $isActive || $isSection ? 'font-bold' : '' }}"
   @if($isActive) aria-current="page" @elseif($isSection) aria-current="true" @endif>
    {{ $item->getLabel() }}
</a>
