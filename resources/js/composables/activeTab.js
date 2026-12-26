// The tab whose page, or a page under it, is open. The longest address wins, because the first tab's is
// often the start of the others'. Pass Inertia's page URL ($page.url), so the highlight follows the page
// while the layout stays mounted.
export function activeTab (tabs, pageUrl) {
  const path = pageUrl.split('?')[0]

  return tabs
    .map(tab => ({ tab, url: tab.url.split('?')[0] }))
    .filter(({ url }) => path === url || path.startsWith(url + '/'))
    .sort((a, b) => b.url.length - a.url.length)[0]?.tab
}
