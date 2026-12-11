import { Link } from 'react-router-dom'
import Footer from '../components/Footer'
import Logo from '../components/Logo'
import CompanyDetails from '../components/CompanyDetails'
import { COMPANY } from '../constants/company'
import { t } from '../i18n'
import LanguageSwitcher from '../components/LanguageSwitcher'

const Section = ({ title, children }) => (
  <section className="mb-8">
    <h2 className="text-lg font-bold text-gray-900 mb-3">{title}</h2>
    <div className="text-sm text-gray-700 leading-relaxed space-y-2">{children}</div>
  </section>
)

export default function TermsOfService() {
  return (
    <div className="min-h-screen bg-slate-50">
      <header className="bg-white border-b border-gray-100 shadow-sm">
        <div className="max-w-3xl mx-auto px-6 h-14 flex items-center justify-between">
          <Link to="/" className="hover:opacity-80 transition-opacity">
            <Logo size="md" />
          </Link>
          <div className="flex items-center gap-3">
            <LanguageSwitcher />
            <Link to="/" className="text-sm text-gray-500 hover:text-gray-900 transition-colors">{t('← Back')}</Link>
          </div>
        </div>
      </header>

      <div className="max-w-3xl mx-auto px-6 py-10">
        <h1 className="text-2xl font-bold text-gray-900 mb-2">{t('Terms of Service')}</h1>
        <p className="text-xs text-gray-400 mb-8">{t('Version 1.0 — last updated 12 May 2026.')}</p>

        <Section title={t('1. General provisions')}>
          <p>
            {t('These Terms of Service (hereinafter:')} <strong>{t('Terms')}</strong>{t(') govern the legal relationship between the service provider and the users of the website')} <strong>nadjisalu.rs</strong> {t('(hereinafter:')} <strong>{t('Website')}</strong>).
          </p>
          <p>
            {t('By using the Website — by browsing, signing up, posting listings or in any other way — the user confirms that they have read the Terms and accept them in full.')}
          </p>
        </Section>

        <Section title={t('2. Subject of the service')}>
          <p>
            {t('The website nadjisalu.rs is an')} <strong>{t('online listings platform')}</strong> {t('that allows owners of venues and business premises to publish rental listings for organising celebrations (weddings, birthdays, corporate and private events), and allows visitors to search these listings and contact the owners.')}
          </p>
          <p>
            {t('The Website operates solely as an')} <strong>{t('intermediary / listings service')}</strong>{t(". The Website is not a party to the contract between the venue owner and the user making the booking. It is not responsible for the actual condition of the venue, the quality of the service, the accuracy of prices, or the fulfilment of the owner's obligations.")}
          </p>
        </Section>

        <Section title={t('3. Registration and user account')}>
          <p>
            {t('Listings can be browsed without registering. Posting a listing requires registration and email address verification.')}
          </p>
          <p>{t('When registering, the user guarantees that they:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('have entered accurate, complete and up-to-date information;')}</li>
            <li>{t('are an adult natural person or an authorised representative of a legal entity;')}</li>
            <li>{t('will not allow third parties to use their account;')}</li>
            <li>{t('will keep their password secret and are responsible for all activity under their account.')}</li>
          </ul>
        </Section>

        <Section title={t('4. Obligations of users who publish listings')}>
          <p>{t('The listing owner undertakes to:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('publish true and accurate information about the venue and the price;')}</li>
            <li>{t('upload only photos and videos they hold the copyright to or are authorised to use;')}</li>
            <li>{t('comply with fire safety, sanitary and other regulations that apply to hospitality venues;')}</li>
            <li>{t('keep the availability calendar and prices up to date;')}</li>
            <li>{t('not publish content that is offensive, discriminatory or unlawful.')}</li>
          </ul>
          <p>
            {t("The service provider reserves the right to remove, without prior notice, any listing that breaches the Terms or the law, and to suspend a user's account temporarily or permanently.")}
          </p>
        </Section>

        <Section title={t('5. Obligations of users who search')}>
          <p>
            {t("Users who search listings undertake to use the Website for its intended purpose, not to misuse owners' contact details for unsolicited communication (spam), and not to copy the Website's content for commercial purposes without written consent.")}
          </p>
        </Section>

        <Section title={t('6. Prices and payment')}>
          <p>
            {t('Posting and viewing listings are free for basic visibility for a given period according to the current price list (monthly, quarterly, semi-annual, annual).')}
          </p>
          <p>
            <strong>{t('Sponsored listings')}</strong> {t('— an optional upgrade at twice the price of the basic plan, which shows the listing at the top of search results and highlights it visually.')}
          </p>
          <p>
            {t('All prices are in euros (EUR). Payment is made electronically through a payment provider. The Website does not store payment card details.')}
          </p>
          <p>
            {t("In accordance with the Consumer Protection Law, the listing owner may withdraw within 14 days of concluding the contract, unless the service has already started at the user's express request.")}
          </p>
        </Section>

        <Section title={t('7. Liability')}>
          <p>
            {t('The website nadjisalu.rs is not a party to the contractual relationship between the venue owner and the user making the booking.')}
            <strong> {t('The Website is not liable')}</strong> {t('for:')}
          </p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('the accuracy, completeness and timeliness of information entered by users;')}</li>
            <li>{t('the actual condition, quality and features of the venue;')}</li>
            <li>{t("the fulfilment of the venue owner's obligations;")}</li>
            <li>{t('damage caused by the owner cancelling a booking;')}</li>
            <li>{t('temporary unavailability of the Website due to technical reasons, maintenance or force majeure.')}</li>
          </ul>
        </Section>

        <Section title={t('8. Intellectual property')}>
          <p>
            {t('All content of the Website (design, logo, source code, database structure) is protected by copyright and may not be copied, downloaded or redistributed without written consent.')}
          </p>
          <p>
            {t('Users keep the copyright to the content they upload (photos, video, text), but grant the service provider a non-exclusive, free licence to display that content on the Website.')}
          </p>
        </Section>

        <Section title={t('9. Changes to the Terms')}>
          <p>
            {t('The provider reserves the right to change the Terms at any time. Changes take effect on the day they are published on the Website. By continuing to use the Website after the changes, the user is deemed to accept the amended Terms.')}
          </p>
        </Section>

        <Section title={t('10. Dispute resolution')}>
          <p>
            {t('These Terms are governed by the law of the Republic of Serbia. Any disputes arising from the use of the Website will be resolved by the competent court in Belgrade if they cannot be settled amicably.')}
          </p>
          <p>
            {t('Consumers have the right to file a complaint with the Ministry of Trade, Tourism and Telecommunications (Consumer Protection Sector).')}
          </p>
        </Section>

        <Section title={t('11. Contact')}>
          <p>
            {t('For any questions about the Terms of Service, you can contact us at:')}
          </p>
          <p>
            {t('Email:')} <strong>{COMPANY.email}</strong><br />
            <CompanyDetails />
          </p>
        </Section>

        <div className="mt-12 p-4 bg-amber-50 border border-amber-100 rounded-xl text-xs text-amber-900">
          <strong>{t('Note:')}</strong> {t('this document is a standard template aligned with the laws of the Republic of Serbia. A legal review by a qualified professional is recommended before going live, especially to adapt it to actual business practice.')}
        </div>
      </div>

      <Footer />
    </div>
  )
}
