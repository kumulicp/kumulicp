<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import CountryDropdown from '@/components/FormInputs/CountryDropdown.vue'
import StateDropdown from '@/components/FormInputs/StateDropdown.vue'
import { Link, useForm } from '@inertiajs/vue3'
import SettingsHeader from '@/components/SettingsHeader.vue'
import SettingsSection from '@/components/SettingsSection.vue'
import SettingsFooter from '@/components/SettingsFooter.vue'
import PricePanel from '@/components/PricePanel.vue'
import { countries } from '@/data/country_phone_codes.json'

</script>
<template>
  <Head>
    <title>{{ domain.name }} {{ $t('organization.webDomains.registration') }} - Control Panel</title>
  </Head>
  <va-card class="mb-4">
    <settings-header :title="domain.name" :subtitle="$t('organization.webDomains.registrationInfo')" icon="app_registration">
      <template #actions>
        <Link href="/settings/domains/availability">
          <va-button preset="secondary" border-color="primary" icon="arrow_back">{{ $t('organization.webDomains.webDomainSetup') }}</va-button>
        </Link>
      </template>
    </settings-header>
    <va-card-content>
      <form class="domain-register" @submit.prevent="form.post('/settings/domains/register/'+domain.name)">
        <div class="domain-register__form">
          <va-alert color="info" icon="info" class="w-full mb-2">
            <strong>{{ $t('organization.webDomains.reviewInfoBelow') }}</strong>
            {{ $t('organization.webDomains.autoPopulatedInfo') }}
          </va-alert>

          <settings-section icon="event_repeat" :title="$t('organization.webDomains.registration')" :description="$t('organization.webDomains.yearsMessage')">
            <va-select
              v-if="!is_premium"
              v-model="form.years"
              id="years"
              class="full-width"
              :options="years"
              immediateValidation
              :label="$t('organization.webDomains.years')"
              :error="!!errors.years"
              :error-messages="$page.props.errors.years"
            />
            <p v-else class="data-table__muted m-0">{{ $t('organization.webDomains.premiumDomain') }}</p>
          </settings-section>

          <settings-section icon="badge" :title="$t('organization.webDomains.registrant')" :description="$t('organization.webDomains.organizationEmailMessage')">
          <va-input
            v-model="form.organization_name"
            class="full-width"
            :label="$t('organization.webDomains.organizationName')"
            immediateValidation
            :error="$page.props.errors.organization_name"
            :error-messages="$page.props.errors.organization_name"
          />
          <va-input
            v-model="form.email_address"
            class="full-width" type="email"
            :label="$t('organization.webDomains.organizationEmail')"
            immediateValidation
            :error="$page.props.errors.email_address"
            :error-messages="$page.props.errors.email_address"
          />
            <div class="settings-section__row">
            <va-input
              v-model="form.first_name"
              class="full-width"
              :label="$t('organization.webDomains.registrantFirstName')"
              immediateValidation
              :error="$page.props.errors.first_name"
              :error-messages="$page.props.errors.first_name"
            />
            <va-input
              v-model="form.last_name"
              class="full-width"
              :label="$t('organization.webDomains.registrantLastName')"
              immediateValidation
              :error="$page.props.errors.last_name"
              :error-messages="$page.props.errors.last_name"
            />
            </div>
            <va-input
              v-model="form.phone"
              class="full-width"
              placeholder="(###) ### ####"
              :label="$t('organization.webDomains.phoneNumber')"
              immediateValidation
              :error="$page.props.errors.phone"
              :error-messages="$page.props.errors.phone"
            >
              <template #prepend>
                <va-select
                  v-model="form.country_phone_code"
                  class="domain-register__phone-code"
                  :options="phone_codes"
                  value-by="code"
                  text-by="code"
                  immediateValidation
                  :error="$page.props.errors.country_phone_code"
                  :error-messages="$page.props.errors.country_phone_code"
                />
              </template>
            </va-input>
          </settings-section>

          <settings-section icon="home" :title="$t('organization.webDomains.address')">
          <va-input
            v-model="form.address_1"
            class="full-width"
            :label="$t('organization.webDomains.addressLine1')"
            immediateValidation
            :error="$page.props.errors.address_1"
            :error-messages="$page.props.errors.address_1"
          />
          <va-input
            v-model="form.address_2"
            class="full-width"
            :label="$t('organization.webDomains.addressLine2')"
            immediateValidation
            :error="$page.props.errors.address_2"
            :error-messages="$page.props.errors.address_2"
          />
            <div class="settings-section__row">
            <va-input
              v-model="form.city"
              class="full-width"
              :label="$t('organization.webDomains.city')"
              immediateValidation
              :error="$page.props.errors.city"
              :error-messages="$page.props.errors.city"
            />
            <va-input
              v-model="form.postal_code"
              class="full-width"
              :label="$t('organization.webDomains.zipPostalCode')"
              immediateValidation
              :error="$page.props.errors.postal_code"
              :error-messages="$page.props.errors.postal_code"
            />
            </div>
            <div class="settings-section__row">
              <state-dropdown class="full-width" :country="form.country" v-model:state="form.state" />
              <country-dropdown class="full-width" v-model:country="form.country" />
            </div>
          </settings-section>

          <settings-section v-if="tld == 'ca'" icon="gavel" :title="$t('organization.webDomains.ciraDetails')">
            <div class="settings-section__row">
              <va-select
                v-model="form.cira_legal_type"
                class="full-width"
                :options="cira_legal_type"
                text-by="text"
                value-by="value"
                :label="$t('organization.webDomains.ciraLegalType')"
                immediateValidation
                :error="$page.props.errors.cira_legal_type"
                :error-messages="$page.props.errors.cira_legal_type"
              />
              <va-select
                v-model="form.cira_language"
                class="full-width"
                :options="cira_language"
                text-by="text"
                value-by="value"
                :label="$t('organization.webDomains.language')"
                immediateValidation
                :error="$page.props.errors.cira_language"
                :error-messages="$page.props.errors.cira_language"
              />
            </div>
            <div class="domain-register__legal">
              <p v-html="$t('organization.webDomains.ciraAgreement1')"></p>
              <p v-html="$t('organization.webDomains.ciraAgreement2')"></p>
              <p v-html="$t('organization.webDomains.ciraAgreement3')"></p>
            </div>
          </settings-section>

          <settings-section icon="handshake" :title="$t('organization.webDomains.terms')">
            <va-checkbox
              v-model="form.accept_terms"
              id="acceptTerms"
              immediateValidation
              :error="$page.props.errors.accept_terms"
              :error-messages="$page.props.errors.accept_terms"
            >
              <template #label>
                <span v-html="$t(registrar === 'spaceship' ? 'organization.webDomains.spaceshipTerms' : 'organization.webDomains.namecheapTerms')"></span>
              </template>
            </va-checkbox>
          </settings-section>

          <settings-footer>
            <va-button id="submit" type="submit" :disabled="form.processing">
              {{ $t('organization.webDomains.register') }}
            </va-button>
          </settings-footer>
        </div>

        <aside class="domain-register__aside">
          <price-panel
            :label="$t('organization.webDomains.totalPrice')"
            :price="is_premium ? '$' + registration_price : price"
            :note="$t('organization.webDomains.pricesInUsd')"
          >
            <va-chip v-if="is_premium" size="small" color="warning">{{ $t('organization.webDomains.premiumDomain') }}</va-chip>
          </price-panel>
        </aside>
      </form>
    </va-card-content>
  </va-card>
</template>

<script lang="ts">
export default {
  layout: (h, page) => h(AppLayout, [page]),
  props: {
    organization: Object,
    user: Object,
    domain: Object,
    standard_prices: Array,
    registration_price: Number,
    is_premium: Boolean,
    tld: String,
    registrar: String,
    errors: Object
  },
  data () {
    const years = []
    Object.keys(this.standard_prices).forEach((year) => {
      years.push(year)
    })

    return {
      phone_codes: countries.sort((a, b) => { return a.code - b.code }),
      years,
      form: useForm({
        years: '1',
        organization_name: this.organization.name,
        email_address: this.organization.email,
        phone: this.organization.phone_number,
        country_phone_code: '+1',
        first_name: this.user.first_name,
        last_name: this.user.last_name,
        address_1: this.organization.address_1,
        address_2: this.organization.address_2,
        city: this.organization.city,
        postal_code: this.organization.postal_code,
        state: this.organization.state,
        country: this.organization.country,
        accept_terms: false,
        tld: this.tld,
        cira_legal_type: '',
        cira_language: ''
      }),
      cira_language: [
        {
          value: 'en',
          text: 'English'
        },
        {
          value: 'fr',
          text: 'French'
        }
      ],
      cira_legal_type: [
        {
          value: 'CCO',
          text: 'Corporation (Canada or Canadian province or territory)'
        },
        {
          value: 'CCT',
          text: 'Canadian citizen'
        },
        {
          value: 'RES',
          text: 'Permanent Resident of Canada'
        },
        {
          value: 'GOV',
          text: 'Government entity in Canada'
        },
        {
          value: 'EDU',
          text: 'Canadian Educational Institution'
        },
        {
          value: 'ASS',
          text: 'Canadian Unincorporated Association'
        },
        {
          value: 'HOP',
          text: 'Canadian Hospital'
        },
        {
          value: 'PRT',
          text: 'Partnership Registered in Canada'
        },
        {
          value: 'TDM',
          text: 'Trade-mark registered in Canada by non-Canadian owner'
        },
        {
          value: 'TRD',
          text: 'Canadian Trade Union'
        },
        {
          value: 'PLT',
          text: 'Canadian Political Party'
        },
        {
          value: 'LAM',
          text: 'Canadian Library, Archive or Museum'
        },
        {
          value: 'TRS',
          text: 'Trust established in Canada'
        },
        {
          value: 'ABO',
          text: 'Aboriginal Peoples (individuals) indigenous to Canada'
        },
        {
          value: 'INB',
          text: 'Indian Band recognized by the Indian Act of Canada'
        },
        {
          value: 'LGR',
          text: 'Legal Representative of a Canadian Citizen or Permanent Resident'
        },
        {
          value: 'OMK',
          text: 'Official marks registered in Canada'
        },
        {
          value: 'MAJ',
          text: 'Her Majesty the Queen'
        }
      ]
    }
  },
  computed: {
    price () {
      let number = this.standard_prices[this.form.years] * this.form.years

      const decimalplaces = 2
      const decimalcharacter = '.'
      const thousandseparater = ','
      number = parseFloat(number)
      const sign = number < 0 ? '-' : ''
      let formatted = new String(number.toFixed(decimalplaces))
      if (decimalcharacter.length && decimalcharacter !== '.') { formatted = formatted.replace(/\./, decimalcharacter) }
      let integer = ''
      let fraction = ''
      const strnumber = new String(formatted)
      const dotpos = decimalcharacter.length ? strnumber.indexOf(decimalcharacter) : -1
      if (dotpos > -1) {
        if (dotpos) { integer = strnumber.substr(0, dotpos) }
        fraction = strnumber.substr(dotpos + 1)
      } else { integer = strnumber }
      if (integer) { integer = String(Math.abs(integer)) }
      while (fraction.length < decimalplaces) { fraction += '0' }
      const temparray = []
      while (integer.length > 3) {
        temparray.unshift(integer.substr(-3))
        integer = integer.substr(0, integer.length - 3)
      }
      temparray.unshift(integer)
      integer = temparray.join(thousandseparater)
      return '$' + sign + integer + decimalcharacter + fraction
    }
  }
}
</script>
<style lang="scss">
  .domain-register {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;

    @media (min-width: 1200px) {
      grid-template-columns: minmax(0, 1fr) 16rem;
    }

    &__aside {
      order: -1;

      @media (min-width: 1200px) {
        order: 0;
        position: sticky;
        top: 1rem;
        align-self: start;
      }
    }

    &__phone-code {
      width: 6.5rem;
      margin-right: 0.5rem;
    }

    &__legal {
      font-size: 0.85rem;
      color: var(--va-text-secondary);

      p {
        margin: 0 0 0.5rem;
      }
    }
  }
</style>
