import { router } from '@inertiajs/vue3'

// The same screens app.css lets swipe their tab lists
const SWIPEABLE = '(max-width: 767.98px), (pointer: coarse)'

function showSelectedTabs () {
  if (!window.matchMedia(SWIPEABLE).matches) return

  document.querySelectorAll('.va-tabs__container').forEach(container => {
    const tab = container.querySelector('.va-tab[aria-selected="true"]')
    if (!tab) return

    // Centred, so there is a neighbour on each side to show there is more
    const offset = tab.getBoundingClientRect().left - container.getBoundingClientRect().left
    container.scrollLeft += offset - (container.clientWidth - tab.offsetWidth) / 2
  })
}

export function keepSelectedTabVisible () {
  // Also fires for the first page. The delay lets the tabs mark which one is selected
  router.on('navigate', () => setTimeout(showSelectedTabs, 100))
}
