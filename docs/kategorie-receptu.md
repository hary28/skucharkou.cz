# Kategorie pro skucharkou.cz

Návrh z 13. 12. 2026 pro redakci a import. [Převod 52 použitých kategorií](kategorie-prevod.csv) zahrnuje četnost, pravidlo a ukázku podle historických zobrazení. Jde o vodítka pro posouzení jednotlivých receptů.

## Srovnání českých kuchařek

| Web | Jak návštěvník vybírá | Co využít |
|---|---|---|
| [Apetit](https://www.apetitonline.cz/recepty) | Oddělené volby pro chod, denní jídlo, techniku, kuchyni a náročnost | Umožnit kombinaci typu jídla se snídaní či večeří |
| [Toprecepty](https://www.toprecepty.cz/kategorie/) | Velké skupiny podle suroviny i druhu jídla, uvnitř detailnější členění | Přímé cesty k drůbeži, vepřovému a moučníkům |
| [Kuchařka pro dceru](https://www.kucharkaprodceru.cz/recepty/) | Krátký seznam známých názvů, společná sekce pro sladké | Spojit moučníky a dezerty, ponechat přímý vstup k těstovinám |
| [Recepty.cz](https://www.recepty.cz/) | Zkratky k běžným potřebám i konkrétním pokrmům | Rychlou večeři nabídnout jedním kliknutím |
| [Prima Fresh](https://fresh.iprima.cz/recepty) | Stálé skupiny doplněné proměnlivými tématy | Sezonní výběry měnit bez překopávání katalogu |

## Podklady

Z 6 041 kandidátů je 21 odložených kvůli možné duplicitě. V 6 020 čekajících záznamech má 5 942 právě jednu starou kategorii. Počty ve sloupci CSV zahrnují všechny výskyty včetně vedlejšího zařazení. Při sčítání skupin zde počítám každý recept jen jednou.

- Moučníky, dezerty a cukroví dohromady zahrnují 1 115 receptů (18,5 %). Překryvy jsou i v názvech, například řezy najdeme mezi moučníky i dezerty.
- Drůbeží, vepřové, hovězí a mleté maso dohromady zahrnují 1 242 receptů (20,6 %). Mleté maso může být současně hovězí i vepřové.
- Polévky mají 429 položek, saláty 293, těstoviny 187, omáčky 145, pomazánky 125 a pečivo 119.
- Historická označení někdy nesedí. Utopenci jsou mezi přílohami, krém do cukroví mezi cukrovím a kuřecí játra se žampiony mají i vegetariánskou kategorii. Počty vyjadřují obsah archivu, nikoli hledanost nebo finální počty po kontrole.

## Doporučený číselník

Každý recept dostane jeden hlavní druh podle toho, co člověk po dokončení postupu servíruje. Podtypy jsou volitelné návrhy. Nové stránky podtypů zveřejnit až po naplnění.

| Druh | Slug | Příklady podtypů |
|---|---|---|
| Hlavní jídla | hlavni-jidla | Guláše, řízky, těstovinová jídla, rizota, pizza, sladká hlavní jídla |
| Polévky | polevky | Vývary, krémové, luštěninové, studené |
| Saláty | salaty | Zeleninové, těstovinové, bramborové, ovocné |
| Předkrmy a chuťovky | predkrmy-a-chutovky | Jednohubky, chlebíčky, toasty, slané rolády |
| Pomazánky | pomazanky | Rybí, sýrové, vaječné, luštěninové |
| Přílohy | prilohy | Knedlíky, přílohové kaše, přílohová rýže |
| Omáčky a dipy | omacky-a-dipy | Samostatné omáčky, dipy, dresinky, marinády |
| Pečivo | pecivo | Chléb, housky, slané pečivo, sladké pečivo |
| Dezerty a moučníky | dezerty | Koláče, buchty a řezy, dorty, cukroví, poháry, zmrzliny |
| Nápoje | napoje | Teplé nápoje, limonády, koktejly |
| Zavařeniny a nakládání | zavareniny-a-nakladani | Džemy, kompoty, nakládaná zelenina |
| Základy, těsta a krémy | zaklady | Těsta, krémy, polevy, zavářky, domácí polotovary |

## Jak to ukázat návštěvníkům

Na první verzi ponechat osm současných ikon a adres. Snídaně a Večeře budou výběry podle denního jídla. Těstoviny budou výběr napříč druhy. Cukroví bude přímý odkaz na část Dezertů. Zbývající čtyři ikony vedou na hlavní druhy. Odkaz Něco sladkého zůstane na /kategorie/dezerty. V rozbaleném menu rozlišit druhy pokrmů, denní jídla a oblíbené suroviny. Nevracet odstraněnou položku Všechny kategorie.

- Denní jídlo umožní kombinovat snídani, svačinu, oběd a večeři. Přidělit jen užitečné možnosti. Každé teplé jídlo nemusí mít současně oběd i večeři.
- Suroviny vybírat z katalogu. Pro tematické stránky použít pouze významné suroviny. Pro lednici a vyhledávání zachovat kompletní složení.
- Způsob přípravy může být pečení, zapékání, smažení, grilování, dušení, vaření, příprava za studena nebo pomalý hrnec. U pečeného kuřete příloha vařená ve vodě není důvod označit celý recept jako vařený.
- Čas a náročnost se čtou z existujících polí. Rychlá večeře = Večeře a maximálně 30 minut celkem. Dokud čas nezahrnuje čekání a pečení, použít jen ověřené recepty.
- Vánoce, Velikonoce a další příležitosti mohou být redakční kolekce. Označení pro diety nebo kojence nepřebírat bez ověření.

## Kontrolní příklady pro AI

| Recept | Hlavní druh | Další zařazení |
|---|---|---|
| Šunkofleky s uzeným masem | Hlavní jídla | Těstoviny, uzené maso, zapékání |
| Těstovinový salát s jogurtem a tofu | Saláty | Těstoviny, tofu |
| Svíčková s masem a knedlíkem | Hlavní jídla | Hovězí maso, česká kuchyně |
| Rajská omáčka bez masa a přílohy | Omáčky a dipy | Rajčata |
| Vanilkové rohlíčky | Dezerty a moučníky | Cukroví, Vánoce |
| Krém do vánočního cukroví | Základy, těsta a krémy | Krémy, Vánoce |
| Kuřecí vývar s nudlemi | Polévky | Vývary, drůbež. Nudle jsou zavářka |
| Lívance s ovocem podávané k snídani | Dezerty a moučníky | Snídaně, ovoce |
| Ovesná kaše jako celé jídlo | Hlavní jídla | Kaše, snídaně |

## Co upravit před automatickým importem

1. Zachovat stávající ID a adresy. ID 1 a 8 jsou denní jídla, 5 je tematický výběr, 7 podtyp s rodičem 6. ID 2, 3, 4 a 6 zůstanou hlavní druhy. Doplnit osm chybějících hlavních druhů.
2. V administraci rozlišit skupinu, rodiče, pořadí a viditelnost v menu. Nyní se celý seznam kategorií propisuje i do ikon, proto ho nejprve oddělit od navigace.
3. Pro podtyp započítat recept i do nadřazeného výpisu. Například cukroví musí být vidět i v dezertech. Recept v každém výpisu počítat jen jednou.
4. MCP nástroj get_recipe_catalog má vracet i skupinu, rodiče a stručné pravidlo. AI načte aktuální ID a vrátí jeden hlavní druh a odpovídající doplňková zařazení. ID ze staré databáze nesmí odesílat jako nová. Při nejasnosti recept zůstane ke kontrole.
5. Na prvních 100 konceptech ručně ověřit zejména překryvy a pro každý typ evidovat opravy. Zkontrolovat také výsledky v průvodci Nevím, co uvařit. Teprve podle výsledků rozšiřovat podtypy.
