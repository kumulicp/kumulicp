import '../css/app.css'

import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { ZiggyVue } from '../../vendor/tightenco/ziggy'
import vuesticGlobalConfig from './services/global-config'
import i18n, { useSingleOrganizationTerms } from './i18n'
import { createVuestic } from 'vuestic-ui'
import stores from './stores'
import 'vuestic-ui/styles/essential.css'
import 'vuestic-ui/styles/typography.css'
import AppLayout from '@/layouts/AppLayout.vue'
import { keepSelectedTabVisible } from './services/tab-scroll'

const modulePages = import.meta.glob('../../modules/**/Resources/js/Pages/**/*.vue')
const corePages = import.meta.glob('./Pages/**/*.vue')

keepSelectedTabVisible()

createInertiaApp({
  resolve: (name) => {
    const [module, pageName] = name.split('::')
    if (module && pageName) {
      const pageImport = modulePages[`../../modules/${module}/Resources/js/Pages/${pageName}.vue`]
      if (pageImport) {
        return pageImport().then(page => {
          page.default.layout = page.default.layout || AppLayout
          return page
        })
      }
    } else {
      const pageImport = corePages[`./Pages/${name}.vue`]
      if (pageImport) {
        return pageImport().then(page => {
          page.default.layout = page.default.layout || AppLayout
          return page
        })
      }
    }
    return null
  },
  progress: {
    color: '#4B5563'
  },
  setup ({ el, App, props, plugin }) {
    const VueApp = createApp({ render: () => h(App, props) })

    const language = props.initialPage.props.language
    if (language) {
      i18n.global.locale.value = language
    }

    // The mode is fixed when the control panel is installed, so the first page says it for good
    if (props.initialPage.props.tenancy?.single) {
      useSingleOrganizationTerms()
    }

    VueApp.use(plugin)
      .use(i18n)
      .use(stores)
      .use(ZiggyVue)
      .use(createVuestic({ config: vuesticGlobalConfig }))
      .mount(el)

    return VueApp
  }
})
