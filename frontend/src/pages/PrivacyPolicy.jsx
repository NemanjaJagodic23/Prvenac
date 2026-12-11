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

export default function PrivacyPolicy() {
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
        <h1 className="text-2xl font-bold text-gray-900 mb-2">{t('Privacy Policy')}</h1>
        <p className="text-xs text-gray-400 mb-8">{t('Version 1.0 — last updated 12 May 2026.')}</p>

        <Section title={t('1. Introduction')}>
          <p>
            {t('This Privacy Policy describes what personal data we collect, for what purposes we process it, what your rights are and how you can control your data.')}
          </p>
          <p>
            {t('This Policy complies with the')} <strong>{t('Law on Personal Data Protection')}</strong> {t('of the Republic of Serbia ("Official Gazette of RS", No. 87/2018) and is in line with the principles of the EU General Data Protection Regulation (GDPR).')}
          </p>
        </Section>

        <Section title={t('2. Data controller')}>
          <p>
            {t('The personal data controller, within the meaning of the Law, is the provider of the website')} <strong>nadjisalu.rs</strong>.
          </p>
          <p>
            {t('Contact:')} <strong>{COMPANY.privacyEmail}</strong><br />
            <CompanyDetails />
          </p>
        </Section>

        <Section title={t('3. What data we collect')}>
          <p>{t('Depending on how you interact with the Website, we collect the following categories of data:')}</p>

          <p className="font-semibold mt-3">{t('When you sign up:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('full name;')}</li>
            <li>{t('email address (needed for verification and communication);')}</li>
            <li>{t('password (stored in encrypted form, never in plain text).')}</li>
          </ul>

          <p className="font-semibold mt-3">{t('When you publish a listing:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('venue details (name, description, capacity, address, coordinates);')}</li>
            <li>{t('booking contact details (name, phone, email — optional);')}</li>
            <li>{t('photos and videos the user uploads voluntarily.')}</li>
          </ul>

          <p className="font-semibold mt-3">{t('Technical data (automatic):')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('IP address and access data (logs);')}</li>
            <li>{t('browser and operating system type;')}</li>
            <li>{t('session cookies for authentication.')}</li>
          </ul>
        </Section>

        <Section title={t('4. Purpose and legal basis of processing')}>
          <p>{t('We process your data only for the following purposes:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>
              <strong>{t('Providing the service')}</strong> {t('(registration, publishing listings, display in search) — legal basis:')} <em>{t('performance of a contract')}</em> {t('(Art. 12(1)(2) ZZPL);')}
            </li>
            <li>
              <strong>{t('Communication')}</strong> {t('(verification email, account notifications) — legal basis:')} <em>{t('performance of a contract')}</em>;
            </li>
            <li>
              <strong>{t('Security and abuse prevention')}</strong> {t('(logs, IP address) — legal basis:')} <em>{t('legitimate interest')}</em> {t('of the controller (Art. 12(1)(6) ZZPL);')}
            </li>
            <li>
              <strong>{t('Compliance with legal obligations')}</strong> {t('(accounting and tax regulations) — legal basis:')} <em>{t('legal obligation')}</em>.
            </li>
          </ul>
          <p>
            {t('Your data is')} <strong>{t('not used')}</strong> {t('for third-party marketing, and we do not sell it.')}
          </p>
        </Section>

        <Section title={t('5. Data retention period')}>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('Account data — while the account is active + 12 months after deletion (to prevent abuse);')}</li>
            <li>{t('Listing data — while the listing is published + 12 months after it expires;')}</li>
            <li>{t('Accounting data about payments — 10 years (Art. 12 of the Accounting Law);')}</li>
            <li>{t('Access logs — up to 6 months.')}</li>
          </ul>
        </Section>

        <Section title={t('6. Who has access to your data')}>
          <p>{t('Access to the data is limited to:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t("the controller's authorised employees, only to the extent needed for their work;")}</li>
            <li>{t('technical service providers (hosting provider, payment provider) — bound by a data processing agreement;')}</li>
            <li>{t('public authorities on request under the law (courts, police, tax administration).')}</li>
          </ul>
          <p>
            {t("The listing owner's contact details (name, phone, email) are")} <strong>{t('publicly available')}</strong> {t('on the listing page — that is the essence of a listings platform. By entering these details, the user agrees to their public display.')}
          </p>
        </Section>

        <Section title={t('7. Transfer of data abroad')}>
          <p>
            {t('Personal data is stored on servers in the Republic of Serbia and is not transferred outside the EU/EEA.')}
          </p>
          <p>
            {t('The Website uses the')} <strong>OpenStreetMap Nominatim</strong> {t("address search service — when you type an address, the query text is sent to Nominatim's server (Germany, EU). To open a venue's location, the user can optionally be redirected to Google Maps (a third party with its own privacy policy).")}
          </p>
        </Section>

        <Section title={t('8. Cookies')}>
          <p>{t('The Website uses:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li><strong>{t('Technical cookies')}</strong> {t('necessary for the website to work (session token for authentication);')}</li>
            <li><strong>localStorage</strong> {t('to store the access token after login.')}</li>
          </ul>
          <p>
            {t('We currently do not use marketing or analytics cookies. If we add any in the future, we will ask for explicit consent through a cookie banner.')}
          </p>
        </Section>

        <Section title={t('9. Your rights')}>
          <p>{t('Under the ZZPL and the GDPR, you have the following rights:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li><strong>{t('Right of access')}</strong> {t('— to find out which of your data we process;')}</li>
            <li><strong>{t('Right to rectification')}</strong> {t('— to update inaccurate or incomplete data;')}</li>
            <li><strong>{t('Right to erasure')}</strong> {t('("to be forgotten") — to request deletion of data that is no longer needed;')}</li>
            <li><strong>{t('Right to restriction of processing')}</strong>;</li>
            <li><strong>{t('Right to data portability')}</strong> {t('to another controller in a structured format;')}</li>
            <li><strong>{t('Right to object')}</strong> {t('to processing based on legitimate interest;')}</li>
            <li><strong>{t('Right to withdraw consent')}</strong> {t('at any time;')}</li>
            <li><strong>{t('Right to lodge a complaint')}</strong> {t('with the Commissioner for Information of Public Importance and Personal Data Protection (')}<a href="https://www.poverenik.rs" target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline">www.poverenik.rs</a>).</li>
          </ul>
          <p>
            {t('You can submit a request to exercise your rights by email to')} <strong>privacy@nadjisalu.rs</strong> {t('or through the contact form. You will receive a reply within 30 days at the latest.')}
          </p>
        </Section>

        <Section title={t('10. Data security')}>
          <p>
            {t('We apply reasonable technical and organisational measures to protect your data from unauthorised access, loss or disclosure:')}
          </p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('password hashing;')}</li>
            <li>{t('HTTPS encryption in transit;')}</li>
            <li>{t('periodic security audits and software updates;')}</li>
            <li>{t('restricted access based on the principle of "least privilege".')}</li>
          </ul>
          <p>
            {t('In the event of a data breach that may pose a risk to your rights, we will notify you and the competent Commissioner within 72 hours.')}
          </p>
        </Section>

        <Section title={t('11. Minors')}>
          <p>
            {t("The Website's services are not intended for persons under 18. If you are a minor, only your parent or guardian may register.")}
          </p>
        </Section>

        <Section title={t('12. Changes to the Privacy Policy')}>
          <p>
            {t('The provider reserves the right to change the Policy. Users will be informed of significant changes by email and by a notice on the Website at least 30 days before the changes take effect.')}
          </p>
        </Section>

        <Section title={t('13. Contact')}>
          <p>
            {t('For any questions about personal data protection:')}
          </p>
          <p>
            {t('Email:')} <strong>{COMPANY.privacyEmail}</strong><br />
            <CompanyDetails />
          </p>
          <p>
            {t('You can also file a complaint directly with the Commissioner:')}<br />
            <strong>{t('Commissioner for Information of Public Importance and Personal Data Protection')}</strong><br />
            {t('Bulevar kralja Aleksandra 15, 11000 Belgrade')}<br />
            <a href="https://www.poverenik.rs" target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline">www.poverenik.rs</a>
          </p>
        </Section>

        <div className="mt-12 p-4 bg-amber-50 border border-amber-100 rounded-xl text-xs text-amber-900">
          <strong>{t('Note:')}</strong> {t('this document is aligned with ZZPL and GDPR principles and is a standard template. A legal and DPO review is recommended before going live.')}
        </div>
      </div>

      <Footer />
    </div>
  )
}
