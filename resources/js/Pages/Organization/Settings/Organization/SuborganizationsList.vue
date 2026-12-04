<script setup lang="ts">
import CountryDropdown from '@/components/FormInputs/CountryDropdown.vue'
import StateDropdown from '@/components/FormInputs/StateDropdown.vue'
import EntityTile from '@/components/EntityTile.vue'
import SettingsHeader from '@/components/SettingsHeader.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { useInputMask, createRegexMask } from 'vuestic-ui'
import { ref } from 'vue'


const phoneNumber = ref()
useInputMask(createRegexMask(/(\+\d \(\d{3}\)|\d{3}) (\d){3}-(\d){4}/), phoneNumber)
</script>
<template>
  <Head>
    <title>{{ $t('organization.settings.suborganizations') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header
      :title="$t('organization.settings.suborganizations')"
      :subtitle="$t('organization.settings.suborganizationCount', meta.total)"
      icon="account_tree"
    >
      <template v-if="can.add_org" #actions>
        <va-button id="createOrg" icon="add" @click="showAddOrg = !showAddOrg">{{ $t('organization.settings.createSuborganization') }}</va-button>
      </template>
    </settings-header>

    <va-card-content>
      <div v-if="organizations.length === 0" class="data-table-empty">
        <va-icon name="account_tree" size="2rem" />
        <div>{{ $t('organization.settings.noSuborganizations') }}</div>
      </div>
      <va-scroll-container v-else class="data-table-box" horizontal>
        <table class="data-table data-table--hoverable">
          <thead>
            <tr>
              <th>{{ $t('common.name') }}</th>
              <th>{{ $t('auth.email') }}</th>
              <th class="data-table__shrink"><span class="sr-only">{{ $t('organization.apps.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="organization in organizations" :key="organization.id">
              <td>
                <div class="data-table__person">
                  <entity-tile icon="account_tree" size="2.25rem" />
                  <Link :href="'/settings/suborganizations/'+organization.id" class="data-table__name">{{ organization.name }}</Link>
                </div>
              </td>
              <td>
                <a v-if="organization.main_contact?.email" :href="'mailto:'+organization.main_contact.email" class="data-table__muted">{{ organization.main_contact.email }}</a>
                <span v-else class="data-table__muted">—</span>
              </td>
              <td class="data-table__shrink">
                <div class="data-table__actions">
                  <Link :href="'/settings/suborganizations/'+organization.id">
                    <va-button
                      preset="plain"
                      icon="edit"
                      :title="$t('common.edit')"
                      :aria-label="$t('common.edit')"
                    />
                  </Link>
                  <va-button
                    :id="'delete'+organization.id"
                    preset="plain"
                    color="danger"
                    icon="delete"
                    :title="$t('common.delete')"
                    :aria-label="$t('common.delete')"
                    @click="showRemoveOrgModal(organization)"
                  />
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </va-scroll-container>

      <va-pagination v-if="meta.pages > 1" v-model="curPageValue" class="mt-4 justify-center" :pages="meta.pages" input @update:modelValue="changePage" />
    </va-card-content>
  </va-card>

  <va-modal v-if="can.add_org" v-model="showAddOrg" no-outside-dismiss no-padding size="small" class="p-0">
    <template #content="{ ok }">
      <form @submit.prevent="form.post('/settings/suborganizations')">
        <va-card-title class="m-0"> {{ $t('organization.settings.addSuborganization') }} </va-card-title>
        <va-card-content class="m-0">
            <va-select
                v-model="form.type"
                :options="org_types"
                id="type"
                class="mb-3"
                text-by="name"
                value-by="value"
                :label="$t('organization.settings.typeOfOrganization')"
                immediateValidation
                :error="$page.props.errors.type"
                :error-messages="$page.props.errors.type"
            />
  
            <va-input
                v-model="form.name"
                id="name"
                class="mb-3"
                :label="$t('organization.settings.organizationName')"
                immediateValidation
                :error="$page.props.errors.name"
                :error-messages="$page.props.errors.name"
            />
  
            <va-input
                v-model="form.description"
                id="description"
                class="mb-3"
                :label="$t('organization.settings.describeOrganization')"
                immediateValidation
                :error="$page.props.errors.description"
                :error-messages="$page.props.errors.description"
            />
  
            <va-input
                v-model="form.email"
                id="email"
                class="mb-3"
                :label="$t('auth.email')"
                immediateValidation
                :error="$page.props.errors.email"
                :error-messages="$page.props.errors.email"
            />
  
            <va-input
                v-model="form.phone_number"
                id="phoneNumber"
                ref="phoneNumber"
                maxlength="30"
                class="mb-3"
                :label="$t('organization.users.phoneNumber')"
                immediateValidation
                :error="$page.props.errors.phone_number"
                :error-messages="$page.props.errors.phone_number"
            />
  
            <va-divider class="mb-3" />
  
            <va-input
                v-model="form.street"
                id="street"
                class="mb-3"
                :label="$t('organization.street')"
                immediateValidation
                :error="$page.props.errors.street"
                :error-messages="$page.props.errors.street"
            />
  
            <va-input
                v-model="form.zipcode"
                id="zipcode"
                class="mb-3"
                :label="$t('organization.zipcode')"
                immediateValidation
                :error="$page.props.errors.zipcode"
                :error-messages="$page.props.errors.zipcode"
            />
  
            <va-input
                v-model="form.city"
                id="city"
                class="mb-3"
                :label="$t('organization.city')"
                immediateValidation
                :error="$page.props.errors.city"
                :error-messages="$page.props.errors.city"
            />
  
            <country-dropdown class="va-input mb-3" v-model:country="form.country" />
  
            <state-dropdown class="va-input mb-3" :country="form.country" v-model:state="form.state" />
  
            <va-divider class="mb-3" />
  
            <va-input
                v-model="form.subdomain"
                id="subdomain"
                maxlength="30"
                class="mb-3"
                :label="$t('organization.settings.subdomainName')"
                immediateValidation
                :error="$page.props.errors.subdomain"
                :error-messages="$page.props.errors.subdomain"
                :messages="$t('organization.settings.subdomainMessage', { url: orgURL })"
            >
                <template #appendInner>
                .{{ base_domain }}
                </template>
            </va-input>
  
            <div id="termsOfUse" class="auth-layout__options d-flex align-center">
                <va-checkbox
                v-model="form.terms_of_use"
                class="mb-0"
                immediateValidation
                :error="$page.props.errors.terms_of_use"
                :error-messages="$page.props.errors.terms_of_use"
                >
                <template #label>
                </template>
                </va-checkbox>
                    <span class="ml-2">
                    {{ $t('organization.settings.iAgreeTo') }}
                    <a :href="terms_url" target="blank" class="va-link">{{ $t('organization.settings.termsOfUse') }}</a>
                    </span>
            </div>
        </va-card-content>
        <va-card-actions align="right" class="">
          <va-button color="textInverted" :disabled="form.processing" @click="ok">{{ $t('common.cancel') }}</va-button>
          <va-button type="submit" :disabled="form.processing" id="submit" class="mr-2 mb-2">{{ $t('common.submit') }}</va-button>
        </va-card-actions>
      </form>
    </template>
  </va-modal>

  <va-modal v-model="showRemoveOrg" hide-default-actions :title="$t('organization.settings.removeOrgTitle', { name: removeOrg.name })"
    :message="$t('organization.settings.removeOrgMessage', { name: removeOrg.name })">
    <template #footer>
      <va-button color="backgroundSecondary" @click="showRemoveOrg = false">
        {{ $t('common.cancel') }}
      </va-button>
      <va-button id="delete" color="danger"
        @click="remove.delete('/settings/suborganizations/' + removeOrg.id); showRemoveOrg = !showRemoveOrg">{{ $t('common.delete') }}</va-button>
    </template>
  </va-modal>
</template>

<script lang="ts">
export default {
  props: {
    organizations: Object,
    terms_url: Object,
    org_types: Object,
    base_domain: Object,
    can: Object,
    errors: Object,
    meta: Object
  },
  data () {
    return {
      curPageValue: this.meta.page,
      showAddOrg: false,
      showRemoveOrg: false,
      removeOrg: {},
      form: useForm({
        username: '',
        contact_email: '',
        password: '',
        password_confirmation: '',
        contact_first_name: '',
        contact_last_name: '',
        contact_phone_number: '',
        type: '',
        name: '',
        email: '',
        phone_number: '',
        subdomain: '',
        description: '',
        street: '',
        zipcode: '',
        city: '',
        state: '',
        country: 'US',
        terms_of_use: false
      }),
      remove: useForm({})
    }
  },
  computed: {
    orgURL () {
      let subdomain = '___'
      if (this.form.subdomain) {
        subdomain = this.form.subdomain
      }

      return subdomain + '.' + this.base_domain
    }
  },
  methods: {
    showRemoveOrgModal (org) {
      this.removeOrg = org
      this.showRemoveOrg = !this.showRemoveOrg
    },
    // The server sends one page at a time
    changePage () {
      const url = location.protocol + '//' + location.host + location.pathname
      router.visit(url + '?page=' + this.curPageValue, { method: 'get', preserveScroll: true })
    }
  }
}
</script>
