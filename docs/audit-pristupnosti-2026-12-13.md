# Audit přístupnosti skucharkou.cz

13. prosince 2026 · Veřejný frontend · Lokální vývojová verze · [WCAG 2.2, úrovně A a AA](https://www.w3.org/TR/WCAG22/)

## Kontrola po opravách

[Výsledky po úpravách](audit-pristupnosti-2026-12-13-po-upravach.json) · 65 scénářů · 18 adres · Edge 158 · axe-core 4.14.1

**Axe ve vzorku nezjistil žádné porušení.** V žádném scénáři nepřesáhl dokument šířku viewportu při běžném nastavení, předepsaných mezerách ani simulaci 200 % písma (text200Overflow). Test zdvojnásobil vypočtenou velikost písma každého prvku. Nevylučuje oříznutí uvnitř komponent a nenahrazuje nativní zoom.

| Nálezy | Oprava a kontrola |
|---|---|
| A1, A9 | Hledání má viditelný obrys 3 px i v režimu vynucených barev. Patička používá světlý obrys #ffe8ab na #103e34. |
| A2, A3 | Lišta vyhrazuje místo podle své výšky. Při průchodu 36 kroky Tab na 320 × 640 zůstaly cíle odkryté. Mobilní menu po odchodu fokusu zmizí, Escape vrací fokus na tlačítko Menu. |
| A4 | Přihlášení má označená ohraničená pole bez tabulky. Ověřené názvy, povinná pole, automatické vyplňování a odmítnutí prázdného formuláře prohlížečem. |
| A5 | Po odebrání suroviny se fokus vrací do hledání nebo na sousední položku. Po odebrání oblíbeného receptu přechází na další kartu nebo zprávu. Ve třech krocích stránkování včetně posledního přešel na první přidaný recept. |
| A6 | Strom přístupnosti ukázal název lednice a správný název každé ze tří otázek. Escape vrací fokus na spouštěč. |
| A7 | První Tab nabídne přechod na hlavní obsah. Přeskočení navigace i hledání fungovalo rovněž bez JavaScriptu. |
| A8 | Odkazy a nadpisy se zalamují. Ověřeno na šířkách 320 a 1366 px, lednice také při 667 × 320. |
| P3 | Karty mají h2 v katalogu a h3 pod nadpisem sekce včetně historie. Stav hledání je dostupný i na homepage. Ukládání používá stabilní název a aria-pressed. Odebrání suroviny má název akce. Galerie rozlišuje snímky pořadím. |

V 51 scénářích axe ponechal některé kontrasty k ruční kontrole. Doplňková kontrola vypočtených barev textu na jednobarevných pozadích ve vzorku nenalezla další chyby. Překryvy, skutečné čtečky, mobilní zařízení, serverové chyby přihlášení a redakční popisy jednotlivých fotografií vyžadují samostatné ověření. Výsledek nepotvrzuje úplnou shodu s WCAG. Administrace nebyla součástí opravy.

## Původní stav před opravami

**Původní verze nesplňovala AA.** Největší potíže má uživatel klávesnice při hledání a na úzkém displeji. Nejprve opravit A1 až A4. Ověřit je znovu před spuštěním.

## Rozsah a metoda

- Edge 158.0.4370.61, axe-core 4.14.1. Test proběhl na lokální kopii. Vývojovou lištu Tracy jsem z kontrolované stránky odstranil. Dočasný profil prohlížeče, bez přihlášení. Zápis statistiky oblíbených byl při testu nahrazen lokální odpovědí 204.
- [Výsledky všech 65 scénářů](audit-pristupnosti-2026-12-13.json) zahrnují 18 cest včetně parametrů. Desktop 1366 × 850, mobil 320 × 640, navíc mobilní menu. Ruční kontroly také při 1366 × 768 a na šířku 667 × 320. Počty zahrnují opakování na různých šířkách.
- Vzorek pokrývá hlavní stránku, oba katalogy receptů, kategorii, inspiraci, seznam a detail suroviny, hledání s výsledky i bez nich, články a detail, cookies, přihlášení, 404, tipy, lednici, oblíbené a detail receptu. Testoval jsem také rozbalené nabídky, našeptávač, galerii, změnu obsahu, kroky průvodce a stránkování.
- Pravidla axe podle značek wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa a best-practice. Ručně jsem kontroloval pohyb klávesnicí, viditelnost a návrat fokusu, vypočtené styly, přístupné názvy, strukturu a chování formulářů a části stromu přístupnosti. Výsledky doplňuje kontrola zdrojových šablon, JS a SCSS.
- Jde o audit vzorku. Nezahrnuje administraci, produkční server, všechny kombinace obsahu, reálnou čtečku obrazovky, hlasové ovládání ani fyzický telefon. Neproběhlo přihlášení k účtu ani odeslání skutečných přihlašovacích údajů. Úplnou shodu nelze potvrdit jen automatickým testem.

## P1 — překážky při ovládání

### A1 · Hledání nemá viditelný fokus

**WCAG 2.4.7 AA.** Na úvodní stránce dojít Tabem na hledání. Na desktopu šlo o sedmý krok. Stejný problém nastane při otevření hledání v detailu. Pole má fokus, ale jeho obrys má styl none a stín okolního prvku se nezmění. Výsledek se opakoval s vynucenými systémovými barvami. Kurzor je snadné přehlédnout.

V `www/css/frontend/home/intro.scss` odstranit vypnutí obrysu u #q a v `base.scss` revidovat obecné potlačení obrysu polí. Zvýraznit pole nebo celý vyhledávací prvek také při :focus-within. Ověřit před zadáním textu, po výběru návrhu a po zavření dialogu.

### A2 · Cookie lišta překrývá zaměřené prvky

**WCAG 2.4.11 AA.** V novém profilu při 320 × 640 ponechat lištu otevřenou, procházet stránku Tabem a počkat na dokončení posunu. Na testovaných datech byly v krocích 22, 24 a 29 zcela zakryté dvě akce uložení receptu a odkaz Těstoviny. Obdélníky prvků ležely celé uvnitř lišty a hit test v jejich středu vrátil lištu.

V `www/css/frontend/cookies.scss` a `www/js/frontend/cookies.js` zabránit překrytí. Preferovat lištu v toku stránky nebo vyhradit prostor podle její aktuální výšky a při změně fokusu odkrýt zakrytý prvek. Samotný spodní okraj obsahu nestačí. Ověřit i Shift+Tab, změnu velikosti textu a průchod bez vyjádření souhlasu.

### A3 · Mobilní menu zůstane nad vyhledáváním

**WCAG 2.4.3 A, riziko 2.4.11 a 2.5.8 AA.** Na 320 px otevřít Menu klávesou Enter. Po čtyřech odkazech další Tab zaměří #q, zatímco menu zůstane otevřené. Střed pole leží pod menu. Axe naměřil odkrytý pruh široký 193,6 a vysoký přibližně 6 px. Část pole je odkrytá, proto nelze z jediného měření tvrdit úplné překrytí.

V `www/js/frontend/site-navigation.js` zavřít nabídku při odchodu fokusu mimo menu a jeho spouštěč. Zachovat Escape i průchod zpět. Po odchodu musí být nový cíl vidět a musí být dosažitelný dotykem. Zopakovat i pro podnabídku kategorií.

### A4 · Přihlašovací pole není vidět

**WCAG 1.4.11 AA, ověřit i 3.3.2 A.** Na /prihlaseni jsou vidět popisky, avšak prázdný e-mail i heslo mají průhledné pozadí, nulový rámeček a žádný stín. Stejné vlastnosti mají okolní buňky. Uživatel obtížně pozná, kam má psát. Submit má také vzhled běžného textu.

V `app/Modules/Frontend/Sign/in.latte` vykreslit formulář pomocí stávajících prvků Nette v explicitní šabloně. Vyznačit hranice polí s kontrastem alespoň 3 : 1 a použít styl tlačítka. Zachovat label, autocomplete a required. Ověřit chybný formát, chybějící údaje a následně i chybu vrácenou serverem.

## P2 — dynamické změny a orientace

### A5 · Po odebrání prvku se ztrácí fokus

**WCAG 2.4.3 A.** Ve všech třech případech se document.activeElement změnil na BODY. Pokračování Tabem může záviset na prohlížeči.

| Jak zopakovat | Kde | Doporučený cíl po změně |
|---|---|---|
| V lednici vybrat surovinu, přejít na její odebrání a stisknout Enter | www/js/frontend/home/pantry.js | Další položka výběru, případně hledání |
| V oblíbených odebrat poslední recept mezerníkem | www/js/frontend/catalog.js | Další karta, u prázdného seznamu zpráva nebo odkaz na katalog |
| Na /tipy-pro-vas?seed=15 opakovaně aktivovat Zobrazit další až na konec | www/js/frontend/pagination.js | První nově přidaný recept, případně stav stránkování |

U všech případů ověřit více položek i poslední položku. Uživatel musí poznat, co se změnilo, a pokračovat bez hledání původního místa. U průběžného načítání se fokus na tlačítku zachoval, nové položky však přibyly před ním.

### A6 · Dialog průvodce a lednice nemá přístupný název

**WCAG 4.1.2 A.** Otevřít „Nevím, co uvařit“ a „Co mám v lednici?“. Ve stromu přístupnosti je dialog bez názvu, ačkoliv uvnitř existuje h2. V `app/Modules/Frontend/_Components/guideDialog.latte` propojit dialog přes aria-labelledby s nadpisem. V `www/js/frontend/home/recipe-guide.js` a `_Components/pantryDialog.latte` zajistit stejné stabilní ID aktuálního nadpisu. Naplnit obsah před otevřením, ověřit všechny tři otázky i úpravu výběru z katalogu.

### A7 · Chybí rychlý přechod na obsah

**WCAG 2.4.1 A.** První Tab vede na logo. Na homepage jsou h1, vyhledávání a rychlé tipy mimo main. V `app/Modules/Frontend/@layout.latte` přidat na začátek odkaz „Přejít na obsah“, který se ukáže při zaměření. V `Home/default.latte` zahrnout úvod do main. Ověřit jednotný cíl na všech šablonách včetně 404. Existence landmarku main pomáhá čtečkám, chybějící odkaz sám o sobě neprokazuje nesplnění kritéria.

### A8 · Zvětšené mezery a dlouhé odkazy

**WCAG 1.4.4, 1.4.10 a 1.4.12 AA.** Při běžném nastavení nebyl ve vzorku zaznamenán vodorovný přesah celé stránky. Při šířce 320 px s řádkováním 1,5, mezerami za odstavcem 2 em, mezi písmeny 0,12 em a slovy 0,16 em končil odkaz „Všechny suroviny“ na souřadnici 347 px. Simulace dvojnásobné velikosti písma na homepage vedla k šířce 533 px. Simulace neodpovídá přesně nativnímu zoomu. Samotný přesah nedokazuje ztrátu obsahu.

V `www/css/frontend/spacing.scss` a `home/sections.scss` povolit zalomení řádku s nadpisem i odkazu .section-link. Prověřit také patičku. Ověřit bez oříznutí textu, s nativním zvětšením a na telefonu.

### A9 · Slabý kontrast obrysu v patičce

**WCAG 1.4.11 AA.** Tabem přejít z loga patičky na Moje oblíbené. Obrys #d65324 na pozadí #103e34 má 2,91 : 1. V `www/css/frontend/footer.scss` nastavit světlý obrys pro :focus-visible a ověřit alespoň 3 : 1. Další vizuální změny odkazu posoudit společně s obrysem.

## P3 — struktura a zpětná vazba

- **Nadpisy, 1.3.1 A a 2.4.6 AA.** V katalogu následuje po h1 přímo h3 karty. V patičce se úroveň odvíjí od náhodného posledního nadpisu stránky. Umožnit h2 pro samostatné výpisy, na homepage ponechat h3 pod h2 sekce. Přeskočení úrovně není automaticky porušení WCAG.
- **Přihlášení, 1.3.1 A.** Výchozí tabulkový renderer vytváří prázdné th u tlačítka. Strom přístupnosti obsahuje prázdné záhlaví. Vyřešit společně s A4.
- **Našeptávač, 4.1.3 AA.** Po zadání zzzzzzz na homepage zmizí nabídka bez zprávy. #search-status existuje pouze ve vyhledávacím dialogu. Přidat shodnou oblast role=status k hlavnímu vyhledávání pro načítání, prázdný výsledek a chybu. Nepředčítat celý seznam při každém znaku.
- **Přepínání oblíbených.** Prověřit čtečkou souběh měnícího se názvu a aria-pressed. U přepínače preferovat stabilní pojmenování se stavem. Odebrání suroviny by kromě názvu mělo sdělovat i akci.

## Interpretace automatických výsledků

| Pravidlo axe | Scénáře | Závěr |
|---|---:|---|
| heading-order | 34 | Opakovaná struktura nadpisů |
| region | 9 | Především úvod homepage, viz A7 |
| empty-table-header | 2 | Jeden formulář ve dvou šířkách |
| label-content-name-mismatch | 2 | U #fav čte strom „Oblíbené recepty (1)“, číslo 1 obsahuje. Rozpor se při ruční kontrole nepotvrdil. |
| target-size | 1 | Překryv při otevřeném mobilním menu, viz A3 |

Čísla se překrývají. Kategorie violations v JSON zahrnuje i doporučení best-practice. Pole review obsahuje neuzavřené automatické kontroly. U 51 scénářů axe potřeboval ručně dořešit některé kontrasty, mimo jiné kvůli překryvům. Nejde o 51 prokázaných chyb. Předchozí samostatné měření oranžového tlačítka s bílým textem dalo 5,58 : 1, při najetí 7,40 : 1 a po uložení 11,93 : 1. To nevylučuje chyby jiných kombinací.

## Co fungovalo a co ještě ověřit

- Šipka dolů v našeptávači nastavila aria-activedescendant a Enter otevřel výsledky podle suroviny. Kategorie šly měnit šipkami, Escape vracel fokus na spouštěč. Escape také vrátil fokus z galerie, vyhledávání a průvodce. Na šířku 667 × 320 bylo dosažitelné tlačítko pro hledání v lednici.
- Přihlašovací pole mají názvy, povinný stav a autocomplete username a current-password. Prázdný formulář neprošel nativní validací. Ověřit správce hesel, vložení hesla a reálné chybové stavy na testovacím účtu.
- Výběrová kontrola fotek, ikon a surovin ukázala popisek fotografie receptu, skryté dekorativní ikony a checkboxy zabalené v label. Obsahovou kvalitu všech fotografií a textových alternativ musí ověřit redakce. U více fotografií odlišit popis jednotlivých záběrů, pokud nesou informaci.
- Ve vzorku nebyla zjištěna zvuková ani video prezentace, časovaný úkol nebo nutnost přetahování. Nespouštěl jsem samostatný test blikání. Ověřit režim omezeného pohybu, vynucené barvy v celých tocích a nativní zoom 200 a 400 %.
- Před uzavřením auditu zopakovat klávesnicí, NVDA s Edge nebo Firefoxem, VoiceOver se Safari na iOS a TalkBack na Androidu. Zvlášť zkontrolovat změny kroku, návrat z dialogů, stav oblíbených, výsledky našeptávání, načítání stránek a přihlášení. Otestovat také skutečně nasazený web bez vývojových nástrojů.

## Jak zopakovat měření

Spustit lokálně z kořene projektu `php -d xdebug.mode=off -S 127.0.0.1:18783 -t www`. V čistém profilu navštívit cesty z JSON, nastavit rozměry a otevřít stav odpovídající poli name. Pro test cookie lišty začít s prázdným úložištěm. Před ostatními zkouškami odmítnout volitelné cookies. Od testu oddělit lištu Tracy. Pro každou stránku spustit axe na dokumentu s výše uvedenými značkami. Při kontrole mezer pořídit druhé měření po přidání pravidel uvedených v A8.

V JSON je passed počet úspěšných pravidel, count počet dotčených uzlů daného pravidla a targets ukázka nejvýše pěti selektorů. Zpráva se vztahuje k prvnímu uzlu. Overflow je kladný rozdíl šířky dokumentu a viewportu v CSS pixelech, spacingOverflow stejná hodnota po změně mezer. Nulový přesah stránky nevylučuje oříznutí uvnitř komponenty.

Metodické podklady poskytuje [W3C WCAG 2.2](https://www.w3.org/TR/WCAG22/), zejména výklad [viditelnosti fokusu](https://www.w3.org/WAI/WCAG22/Understanding/focus-visible.html), [překrytí fokusu](https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html) a [velikosti cíle](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html).
