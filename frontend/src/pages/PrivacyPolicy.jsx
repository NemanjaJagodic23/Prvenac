import { Link } from 'react-router-dom'
import Footer from '../components/Footer'
import Logo from '../components/Logo'
import CompanyDetails from '../components/CompanyDetails'
import { COMPANY } from '../constants/company'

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
          <Link to="/" className="text-sm text-gray-500 hover:text-gray-900 transition-colors">← Nazad</Link>
        </div>
      </header>

      <div className="max-w-3xl mx-auto px-6 py-10">
        <h1 className="text-2xl font-bold text-gray-900 mb-2">Politika privatnosti</h1>
        <p className="text-xs text-gray-400 mb-8">Verzija 1.0 — poslednje ažurirano 12.05.2026.</p>

        <Section title="1. Uvod">
          <p>
            Ova Politika privatnosti opisuje koje podatke o ličnosti prikupljamo, u koje svrhe ih obrađujemo, koja
            su Vaša prava i kako možete ostvariti kontrolu nad svojim podacima.
          </p>
          <p>
            Politika je usaglašena sa <strong>Zakonom o zaštiti podataka o ličnosti</strong> Republike Srbije
            ("Sl. glasnik RS", br. 87/2018) i u skladu je sa principima Opšte uredbe o zaštiti podataka EU (GDPR).
          </p>
        </Section>

        <Section title="2. Rukovalac podacima">
          <p>
            Rukovalac podacima o ličnosti, u smislu Zakona, je pružalac usluge sajta <strong>nadjisalu.rs</strong>.
          </p>
          <p>
            Kontakt: <strong>{COMPANY.privacyEmail}</strong><br />
            <CompanyDetails />
          </p>
        </Section>

        <Section title="3. Koje podatke prikupljamo">
          <p>U zavisnosti od tipa interakcije sa Sajtom, prikupljamo sledeće kategorije podataka:</p>

          <p className="font-semibold mt-3">Pri registraciji:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>ime i prezime;</li>
            <li>email adresa (potrebna za verifikaciju i komunikaciju);</li>
            <li>lozinka (čuva se u kriptovanom obliku, nikada u izvornom).</li>
          </ul>

          <p className="font-semibold mt-3">Pri objavljivanju oglasa:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>podaci o sali (naziv, opis, kapacitet, adresa, koordinate);</li>
            <li>kontakt podaci za rezervaciju (ime, telefon, email — opciono);</li>
            <li>fotografije i video snimci koje korisnik dobrovoljno postavlja.</li>
          </ul>

          <p className="font-semibold mt-3">Tehnički podaci (automatski):</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>IP adresa i podaci o pristupu (logovi);</li>
            <li>tip pretraživača i operativnog sistema;</li>
            <li>session cookies za autentifikaciju.</li>
          </ul>
        </Section>

        <Section title="4. Svrha i pravni osnov obrade">
          <p>Vaše podatke obrađujemo isključivo u sledeće svrhe:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>
              <strong>Pružanje usluge</strong> (registracija, objavljivanje oglasa, prikaz na pretrazi) —
              pravni osnov: <em>izvršenje ugovora</em> (čl. 12 st. 1 t. 2 ZZPL);
            </li>
            <li>
              <strong>Komunikacija</strong> (verifikacioni email, obaveštenja o nalogu) —
              pravni osnov: <em>izvršenje ugovora</em>;
            </li>
            <li>
              <strong>Bezbednost i sprečavanje zloupotreba</strong> (logovi, IP adresa) —
              pravni osnov: <em>legitimni interes</em> rukovaoca (čl. 12 st. 1 t. 6 ZZPL);
            </li>
            <li>
              <strong>Ispunjenje zakonskih obaveza</strong> (računovodstveni i poreski propisi) —
              pravni osnov: <em>zakonska obaveza</em>.
            </li>
          </ul>
          <p>
            Vaše podatke <strong>ne koristimo</strong> za marketing trećih lica, niti ih prodajemo.
          </p>
        </Section>

        <Section title="5. Period čuvanja podataka">
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>Podaci o nalogu — dok je nalog aktivan + 12 meseci nakon brisanja (radi sprečavanja zloupotreba);</li>
            <li>Podaci o oglasu — dok je oglas objavljen + 12 meseci nakon isteka;</li>
            <li>Računovodstveni podaci o plaćanjima — 10 godina (čl. 12. Zakona o računovodstvu);</li>
            <li>Logovi pristupa — do 6 meseci.</li>
          </ul>
        </Section>

        <Section title="6. Ko ima pristup Vašim podacima">
          <p>Pristup podacima imaju:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>ovlašćeni zaposleni rukovaoca, isključivo u meri potrebnoj za obavljanje posla;</li>
            <li>pružaoci tehničkih usluga (hosting provider, provajder platnog prometa) — vezani ugovorom o obradi;</li>
            <li>državni organi po zahtevu na osnovu zakona (sud, policija, poreska uprava).</li>
          </ul>
          <p>
            Kontakt podaci vlasnika oglasa (ime, telefon, email) su <strong>javno dostupni</strong> na stranici oglasa
            — to je suština oglasne platforme. Korisnik unosom ovih podataka pristaje na njihovu javnu objavu.
          </p>
        </Section>

        <Section title="7. Prenos podataka u inostranstvo">
          <p>
            Podaci o ličnosti čuvaju se na serverima u Republici Srbiji i ne prenose se izvan EU/EEA.
          </p>
          <p>
            Sajt koristi <strong>OpenStreetMap Nominatim</strong> servis za pretragu adresa — pri kucanju adrese,
            tekst upita se šalje serveru Nominatim-a (Nemačka, EU). Za otvaranje lokacije sale, korisnik
            opciono pokreće preusmeravanje na Google Maps (treća strana sa sopstvenom politikom privatnosti).
          </p>
        </Section>

        <Section title="8. Kolačići (cookies)">
          <p>Sajt koristi:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li><strong>Tehničke kolačiće</strong> neophodne za rad sajta (session token za autentifikaciju);</li>
            <li><strong>localStorage</strong> za čuvanje pristupnog tokena nakon prijave.</li>
          </ul>
          <p>
            Trenutno ne koristimo marketing niti analitičke kolačiće. Ako u budućnosti dodamo takve, zatražićemo
            izričitu saglasnost putem kolačić bannera.
          </p>
        </Section>

        <Section title="9. Vaša prava">
          <p>U skladu sa ZZPL i GDPR, imate sledeća prava:</p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li><strong>Pravo na pristup</strong> — da dobijete informaciju koje Vaše podatke obrađujemo;</li>
            <li><strong>Pravo na ispravku</strong> — da ažurirate netačne ili nepotpune podatke;</li>
            <li><strong>Pravo na brisanje</strong> ("zaborav") — da zatražite brisanje podataka kada više nisu neophodni;</li>
            <li><strong>Pravo na ograničenje obrade</strong>;</li>
            <li><strong>Pravo na prenos podataka</strong> drugom rukovaocu u strukturisanom formatu;</li>
            <li><strong>Pravo na prigovor</strong> protiv obrade zasnovane na legitimnom interesu;</li>
            <li><strong>Pravo na opoziv saglasnosti</strong> u svakom trenutku;</li>
            <li><strong>Pravo na pritužbu</strong> Povereniku za informacije od javnog značaja i zaštitu podataka o ličnosti
              (<a href="https://www.poverenik.rs" target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline">www.poverenik.rs</a>).</li>
          </ul>
          <p>
            Zahtev za ostvarivanje prava možete podneti na email <strong>privacy@nadjisalu.rs</strong> ili putem
            kontakt forme. Odgovor ćete dobiti najkasnije u roku od 30 dana.
          </p>
        </Section>

        <Section title="10. Bezbednost podataka">
          <p>
            Primjenjujemo razumne tehničke i organizacione mere za zaštitu Vaših podataka od neovlašćenog pristupa,
            gubitka ili otkrivanja:
          </p>
          <ul className="list-disc list-inside ml-3 space-y-1">
            <li>kriptovanje lozinki (hashing);</li>
            <li>HTTPS enkripcija u prenosu;</li>
            <li>periodični security audit i ažuriranja softvera;</li>
            <li>ograničen pristup po principu "minimalnih ovlašćenja".</li>
          </ul>
          <p>
            U slučaju povrede bezbednosti podataka koja može da prouzrokuje rizik za Vaša prava, obavestićemo Vas
            i nadležnog Poverenika u roku od 72 sata.
          </p>
        </Section>

        <Section title="11. Maloletna lica">
          <p>
            Usluge Sajta nisu namenjene licima mlađim od 18 godina. Ako ste maloletni, registraciju može izvršiti
            isključivo Vaš roditelj ili staratelj.
          </p>
        </Section>

        <Section title="12. Izmene Politike privatnosti">
          <p>
            Pružalac zadržava pravo izmene Politike. O značajnim izmenama korisnici će biti obavešteni email-om
            i obaveštenjem na Sajtu najmanje 30 dana pre stupanja izmena na snagu.
          </p>
        </Section>

        <Section title="13. Kontakt">
          <p>
            Za sva pitanja u vezi sa zaštitom podataka o ličnosti:
          </p>
          <p>
            E-mail: <strong>{COMPANY.privacyEmail}</strong><br />
            <CompanyDetails />
          </p>
          <p>
            Pritužbu možete podneti i direktno Povereniku:<br />
            <strong>Poverenik za informacije od javnog značaja i zaštitu podataka o ličnosti</strong><br />
            Bulevar kralja Aleksandra 15, 11000 Beograd<br />
            <a href="https://www.poverenik.rs" target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline">www.poverenik.rs</a>
          </p>
        </Section>

        <div className="mt-12 p-4 bg-amber-50 border border-amber-100 rounded-xl text-xs text-amber-900">
          <strong>Napomena:</strong> ovaj dokument je usaglašen sa ZZPL i GDPR principima i predstavlja standardni
          template. Pre puštanja u prod preporučuje se pravna i DPO provera.
        </div>
      </div>

      <Footer />
    </div>
  )
}
