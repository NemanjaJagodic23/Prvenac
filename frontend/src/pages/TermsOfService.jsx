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
            <Link to="/" className="text-sm text-gray-500 hover:text-gray-900 transition-colors">{t('← Nazad')}</Link>
          </div>
        </div>
      </header>

      <div className="max-w-3xl mx-auto px-6 py-10">
        <h1 className="text-2xl font-bold text-gray-900 mb-2">{t('Uslovi korišćenja')}</h1>
        <p className="text-xs text-gray-400 mb-8">{t('Verzija 1.0 — poslednje ažurirano 12.05.2026.')}</p>

        <Section title={t('1. Opšte odredbe')}>
          <p>
            {t('Ovi Uslovi korišćenja (u daljem tekstu:')} <strong>{t('Uslovi')}</strong>{t(') regulišu pravni odnos između pružaoca usluge i korisnika sajta')} <strong>nadjisalu.rs</strong> {t('(u daljem tekstu:')} <strong>{t('Sajt')}</strong>).
          </p>
          <p>
            {t('Korišćenjem Sajta — pregledanjem, registracijom, postavljanjem oglasa ili na bilo koji drugi način — korisnik potvrđuje da je upoznat sa Uslovima i da ih u celosti prihvata.')}
          </p>
        </Section>

        <Section title={t('2. Predmet usluge')}>
          <p>
            {t('Sajt nadjisalu.rs predstavlja')} <strong>{t('oglasnu platformu')}</strong> {t('koja omogućava vlasnicima sala i poslovnih prostora da objavljuju oglase za izdavanje u svrhu organizacije proslava (venčanja, rođendana, korporativnih i privatnih događaja), kao i posetiocima da pretražuju te oglase i stupe u kontakt sa vlasnicima.')}
          </p>
          <p>
            {t('Sajt funkcioniše isključivo kao')} <strong>{t('posrednik / oglasni servis')}</strong>{t('. Sajt nije strana u ugovoru između vlasnika sale i korisnika koji rezerviše. Ne snosi odgovornost za stvarno stanje sale, kvalitet usluge, tačnost cena, niti za ispunjenje obaveza vlasnika.')}
          </p>
        </Section>

        <Section title={t('3. Registracija i korisnički nalog')}>
          <p>
            {t('Pregledanje oglasa moguće je bez registracije. Postavljanje oglasa zahteva registraciju i potvrdu email adrese.')}
          </p>
          <p>{t('Pri registraciji korisnik garantuje da:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('su uneti podaci tačni, potpuni i ažurni;')}</li>
            <li>{t('je punoletna fizička osoba ili ovlašćeni zastupnik pravnog lica;')}</li>
            <li>{t('neće dozvoliti trećim licima korišćenje svog naloga;')}</li>
            <li>{t('obezbeđuje tajnost lozinke i odgovara za sve aktivnosti pod svojim nalogom.')}</li>
          </ul>
        </Section>

        <Section title={t('4. Obaveze korisnika koji objavljuje oglas')}>
          <p>{t('Vlasnik oglasa se obavezuje da:')}</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('objavljuje istinite i tačne podatke o sali i ceni;')}</li>
            <li>{t('postavlja samo fotografije i video snimke za koje ima autorska prava ili ovlašćenje;')}</li>
            <li>{t('poštuje propise o zaštiti od požara, sanitarne i druge propise koji se odnose na ugostiteljske objekte;')}</li>
            <li>{t('blagovremeno ažurira kalendar zauzetosti i cene;')}</li>
            <li>{t('ne objavljuje sadržaj koji vređa, diskriminiše ili je u suprotnosti sa zakonom.')}</li>
          </ul>
          <p>
            {t('Pružalac usluge zadržava pravo da bez prethodne najave ukloni oglas koji krši Uslove ili propise, kao i da privremeno ili trajno suspenduje nalog korisnika.')}
          </p>
        </Section>

        <Section title={t('5. Obaveze korisnika koji pretražuje')}>
          <p>
            {t('Korisnici koji pretražuju oglase obavezuju se da Sajt koriste u skladu sa namenom, neće zloupotrebljavati kontakt podatke vlasnika za neželjenu komunikaciju (spam), i neće preuzimati sadržaj Sajta u komercijalne svrhe bez pisane saglasnosti.')}
          </p>
        </Section>

        <Section title={t('6. Cene i plaćanje')}>
          <p>
            {t('Postavljanje i pregled oglasa su besplatni za osnovnu vidljivost u određenom periodu prema važećem cenovniku (mesečno, kvartalno, polugodišnje, godišnje).')}
          </p>
          <p>
            <strong>{t('Sponzorisani oglasi')}</strong> {t('— opciono unapređenje uz dvostruku cenu osnovnog paketa, koje obezbeđuje prikaz oglasa na vrhu rezultata pretrage i vizuelno isticanje.')}
          </p>
          <p>
            {t('Sve cene izražene su u evrima (EUR). Plaćanje se vrši elektronski putem provajdera platnog prometa. Sajt ne čuva podatke o platnim karticama.')}
          </p>
          <p>
            {t('U skladu sa Zakonom o zaštiti potrošača, vlasnik oglasa ima pravo na odustanak u roku od 14 dana od dana zaključenja ugovora, osim ako je usluga već započela sa korišćenjem na izričit zahtev korisnika.')}
          </p>
        </Section>

        <Section title={t('7. Odgovornost')}>
          <p>
            {t('Sajt nadjisalu.rs nije strana u ugovornom odnosu između vlasnika sale i korisnika koji vrši rezervaciju.')}
            <strong> {t('Sajt ne odgovara')}</strong> {t('za:')}
          </p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>{t('tačnost, potpunost i aktuelnost podataka koje su uneli korisnici;')}</li>
            <li>{t('realno stanje, kvalitet i karakteristike sale;')}</li>
            <li>{t('ispunjavanje preuzetih obaveza vlasnika sale;')}</li>
            <li>{t('štetu nastalu zbog otkaza rezervacije od strane vlasnika;')}</li>
            <li>{t('privremenu nedostupnost Sajta zbog tehničkih razloga, održavanja ili više sile.')}</li>
          </ul>
        </Section>

        <Section title={t('8. Intelektualna svojina')}>
          <p>
            {t('Sav sadržaj Sajta (dizajn, logo, programski kod, struktura baze podataka) predmet je autorskog prava i ne sme se kopirati, preuzimati niti redistribuirati bez pisane saglasnosti.')}
          </p>
          <p>
            {t('Korisnici zadržavaju autorska prava na sadržaj koji postavljaju (slike, video, tekst), ali pružaocu usluge daju neisključivu, besplatnu licencu za prikaz tog sadržaja u okviru Sajta.')}
          </p>
        </Section>

        <Section title={t('9. Izmene Uslova')}>
          <p>
            {t('Pružalac zadržava pravo izmene Uslova u svakom trenutku. Izmene stupaju na snagu danom objave na Sajtu. Nastavkom korišćenja nakon izmena smatra se da korisnik prihvata izmenjene Uslove.')}
          </p>
        </Section>

        <Section title={t('10. Rešavanje sporova')}>
          <p>
            {t('Na ove Uslove primenjuje se pravo Republike Srbije. Sve sporove proistekle iz korišćenja Sajta rešavaće stvarno nadležan sud u Beogradu, ako mirno rešavanje ne uspe.')}
          </p>
          <p>
            {t('Potrošači imaju pravo da podnesu prigovor Ministarstvu trgovine, turizma i telekomunikacija (Sektor za zaštitu potrošača).')}
          </p>
        </Section>

        <Section title={t('11. Kontakt')}>
          <p>
            {t('Za sva pitanja u vezi sa Uslovima korišćenja, možete nas kontaktirati na:')}
          </p>
          <p>
            {t('E-mail:')} <strong>{COMPANY.email}</strong><br />
            <CompanyDetails />
          </p>
        </Section>

        <div className="mt-12 p-4 bg-amber-50 border border-amber-100 rounded-xl text-xs text-amber-900">
          <strong>{t('Napomena:')}</strong> {t('ovaj dokument predstavlja standardni template usaglašen sa zakonima Republike Srbije. Pre puštanja u rad preporučuje se pravna provera od strane stručnog lica, posebno radi prilagođavanja stvarnoj poslovnoj praksi.')}
        </div>
      </div>

      <Footer />
    </div>
  )
}
