/// Türkiye'de yaygın araçların marka → model → renk listesi. Web panelindeki listeyle
/// (park-yonetim/resources/js/vehicle-catalog.js) aynıdır; biri değişince diğeri de güncellenmelidir.
const otherOption = 'Diğer';

const _palettes = <String, List<String>>{
  'car': ['Beyaz', 'Siyah', 'Gri', 'Gümüş', 'Füme', 'Lacivert', 'Mavi', 'Kırmızı', 'Bordo', 'Yeşil', 'Turuncu', 'Sarı', 'Kahverengi', 'Bej'],
  'sport': ['Beyaz', 'Siyah', 'Gri', 'Gümüş', 'Lacivert', 'Mavi', 'Kırmızı', 'Yeşil', 'Turuncu', 'Sarı', 'Mor'],
  'van': ['Beyaz', 'Siyah', 'Gri', 'Gümüş', 'Füme', 'Lacivert', 'Mavi', 'Kırmızı', 'Yeşil', 'Turuncu', 'Sarı', 'Kahverengi'],
  'classic': ['Beyaz', 'Siyah', 'Gri', 'Lacivert', 'Mavi', 'Kırmızı', 'Bordo', 'Yeşil', 'Sarı', 'Kahverengi', 'Bej'],
};

/// Marka: {palet: "Model, Model, …"}
const _catalog = <String, Map<String, String>>{
  'Alfa Romeo': {
    'car': '147, 156, 159, Giulia, Giulietta, Junior, MiTo, Stelvio, Tonale',
  },
  'Audi': {
    'car': 'A1, A3, A4, A5, A6, A7, A8, e-tron, Q2, Q3, Q4 e-tron, Q5, Q7, Q8',
    'sport': 'R8, RS3, RS6, TT',
  },
  'BMW': {
    'car': '1 Serisi, 2 Serisi, 3 Serisi, 4 Serisi, 5 Serisi, 6 Serisi, 7 Serisi, i3, i4, i5, i7, iX, iX1, iX3, X1, X2, X3, X4, X5, X6, X7',
    'sport': '8 Serisi, M2, M3, M4, M5, Z4',
  },
  'BYD': {
    'car': 'Atto 3, Dolphin, Han, Seal, Seal U, Tang',
  },
  'Chery': {
    'car': 'Omoda 5, Tiggo 7 Pro, Tiggo 8 Pro',
  },
  'Chevrolet': {
    'car': 'Aveo, Captiva, Cruze, Epica, Kalos, Lacetti, Rezzo, Spark, Trax',
    'sport': 'Camaro, Corvette',
  },
  'Citroën': {
    'car': 'C1, C2, C3, C3 Aircross, C4, C4 Cactus, C4 Picasso, C4 X, C5, C5 Aircross, C-Elysée, DS3, Saxo, Xsara',
    'van': 'Berlingo, Jumper, Jumpy, Nemo',
  },
  'Cupra': {
    'car': 'Ateca, Born, Formentor, Leon, Terramar',
  },
  'Dacia': {
    'car': 'Dokker, Duster, Jogger, Lodgy, Logan, Sandero, Spring',
    'van': 'Dokker Van',
  },
  'Daewoo': {
    'car': 'Espero, Lanos, Matiz, Nexia, Nubira',
  },
  'Daihatsu': {
    'car': 'Cuore, Materia, Sirion, Terios',
  },
  'DFSK': {
    'car': 'Fengon 500, Fengon 580, Seres 3',
    'van': 'C31, C35',
  },
  'DS': {
    'car': 'DS 3 Crossback, DS 4, DS 7, DS 9',
  },
  'Fiat': {
    'car': '500, 500L, 500X, 600, Albea, Bravo, Egea, Egea Cross, Idea, Linea, Marea, Palio, Panda, Punto, Siena, Stilo, Tipo, Uno',
    'van': 'Doblo, Ducato, Fiorino, Pratico, Scudo',
    'classic': '124, 131',
  },
  'Ford': {
    'car': 'B-Max, C-Max, EcoSport, Edge, Escort, Fiesta, Focus, Fusion, Galaxy, Ka, Kuga, Mondeo, Mustang Mach-E, Puma, S-Max',
    'sport': 'Mustang',
    'van': 'Ranger, Tourneo Connect, Tourneo Courier, Tourneo Custom, Transit, Transit Connect, Transit Courier, Transit Custom',
    'classic': 'Taunus',
  },
  'Geely': {
    'car': 'Emgrand, Familia, FC',
  },
  'Honda': {
    'car': 'Accord, City, Civic, CR-V, e:Ny1, HR-V, Jazz',
    'sport': 'Civic Type R, CRX, S2000',
  },
  'Hyundai': {
    'car': 'Accent, Accent Blue, Accent Era, Bayon, Elantra, Getz, i10, i20, i30, i40, Inster, Ioniq, Ioniq 5, Ioniq 6, ix20, ix35, Kona, Matrix, Santa Fe, Sonata, Tucson',
    'van': 'H-100, H-1, Staria, Starex',
  },
  'Infiniti': {
    'car': 'Q30, Q50, QX30, QX70',
  },
  'Isuzu': {
    'van': 'D-Max, N Serisi',
  },
  'Iveco': {
    'van': 'Daily, Eurocargo',
  },
  'Jaguar': {
    'car': 'E-Pace, F-Pace, I-Pace, XE, XF, XJ',
    'sport': 'F-Type',
  },
  'Jeep': {
    'car': 'Avenger, Cherokee, Compass, Grand Cherokee, Renegade, Wrangler',
  },
  'Karsan': {
    'van': 'J9, J10, Jest',
  },
  'Kia': {
    'car': 'Bongo, Carnival, Ceed, Cerato, EV3, EV6, EV9, Magentis, Niro, Picanto, Pro Ceed, Rio, Sorento, Soul, Sportage, Stonic, Venga, XCeed',
  },
  'Lada': {
    'car': 'Kalina, Niva, Vesta',
    'classic': 'Samara, Vega',
  },
  'Lancia': {
    'car': 'Delta, Ypsilon',
  },
  'Land Rover': {
    'car': 'Defender, Discovery, Discovery Sport, Freelander, Range Rover, Range Rover Evoque, Range Rover Sport, Range Rover Velar',
  },
  'Lexus': {
    'car': 'ES, IS, LBX, NX, RX, UX',
  },
  'Maserati': {
    'car': 'Ghibli, Grecale, Levante, Quattroporte',
    'sport': 'GranTurismo',
  },
  'Mazda': {
    'car': '2, 3, 5, 6, 323, 626, CX-3, CX-5, CX-30',
    'sport': 'MX-5',
  },
  'Mercedes-Benz': {
    'car': 'A Serisi, B Serisi, C Serisi, CLA, CLK, CLS, E Serisi, EQA, EQB, EQC, EQE, EQS, G Serisi, GLA, GLB, GLC, GLE, GLS, ML Serisi, S Serisi',
    'sport': 'AMG GT, SL, SLK',
    'van': 'Citan, Sprinter, V Serisi, Vaneo, Viano, Vito',
  },
  'MG': {
    'car': '4, EHS, HS, Marvel R, ZS',
    'sport': 'Cyberster',
  },
  'MINI': {
    'car': 'Aceman, Clubman, Cooper, Countryman, One',
  },
  'Mitsubishi': {
    'car': 'ASX, Attrage, Carisma, Colt, Eclipse Cross, Lancer, Outlander, Space Star',
    'van': 'Canter, L200, L300',
  },
  'Nissan': {
    'car': 'Almera, Ariya, Juke, Leaf, Micra, Note, Primera, Pulsar, Qashqai, X-Trail',
    'sport': '350Z, 370Z, GT-R',
    'van': 'Navara, NV200, Skystar',
  },
  'Opel': {
    'car': 'Adam, Agila, Antara, Astra, Corsa, Crossland, Frontera, Grandland, Insignia, Karl, Meriva, Mokka, Omega, Signum, Vectra, Zafira',
    'sport': 'Tigra',
    'van': 'Combo, Movano, Vivaro',
  },
  'Peugeot': {
    'car': '106, 107, 108, 2008, 206, 207, 208, 3008, 301, 306, 307, 308, 406, 407, 408, 5008, 508',
    'sport': 'RCZ',
    'van': 'Bipper, Boxer, Expert, Partner, Rifter',
  },
  'Porsche': {
    'car': 'Cayenne, Macan, Panamera, Taycan',
    'sport': '718 Boxster, 718 Cayman, 911',
  },
  'Renault': {
    'car': 'Austral, Boreal, Captur, Clio, Duster, Espace, Fluence, Grand Scenic, Kadjar, Koleos, Laguna, Latitude, Megane, Megane E-Tech, Modus, Rafale, Scenic, Symbol, Taliant, Talisman, Twingo, Zoe',
    'van': 'Express, Kangoo, Master, Trafic',
    'classic': 'Broadway, Fairway, Renault 9, Renault 11, Renault 12, Renault 19, Renault 21',
  },
  'Seat': {
    'car': 'Altea, Arona, Ateca, Cordoba, Ibiza, Leon, Tarraco, Toledo',
  },
  'Skoda': {
    'car': 'Citigo, Elroq, Enyaq, Fabia, Kamiq, Karoq, Kodiaq, Octavia, Rapid, Roomster, Scala, Superb, Yeti',
  },
  'Skywell': {
    'car': 'ET5',
  },
  'Smart': {
    'car': '#1, #3, ForFour, ForTwo',
  },
  'SsangYong': {
    'car': 'Korando, Rexton, Tivoli, Torres, XLV',
    'van': 'Actyon Sports, Musso',
  },
  'Subaru': {
    'car': 'Forester, Impreza, Legacy, Outback, Solterra, XV',
    'sport': 'BRZ, WRX STI',
  },
  'Suzuki': {
    'car': 'Alto, Baleno, Grand Vitara, Ignis, Jimny, S-Cross, Splash, Swift, SX4, Vitara',
  },
  'Tesla': {
    'car': 'Model 3, Model S, Model X, Model Y',
  },
  'TOGG': {
    'car': 'T10F, T10X',
  },
  'Tofaş': {
    'classic': 'Doğan, Kartal, Murat 124, Murat 131, Serçe, Şahin',
  },
  'Toyota': {
    'car': 'Auris, Avensis, bZ4X, C-HR, Camry, Corolla, Corolla Cross, Corolla Hatchback, Land Cruiser, Prius, RAV4, Urban Cruiser, Verso, Yaris, Yaris Cross',
    'sport': 'GR86, Supra',
    'van': 'Hilux, Proace, Proace City',
  },
  'Volkswagen': {
    'car': 'Arteon, Beetle, Bora, Golf, ID.3, ID.4, ID.7, Jetta, Passat, Polo, Sharan, T-Cross, T-Roc, Taigo, Tiguan, Touareg, Touran, Up, Vento',
    'sport': 'Scirocco',
    'van': 'Amarok, Caddy, Caravelle, Crafter, Multivan, Transporter, Volt',
  },
  'Volvo': {
    'car': 'C30, C40, EX30, S40, S60, S80, S90, V40, V60, V90, XC40, XC60, XC90',
  },
};

const _alphabet = 'aâbcçdefgğhıiîjklmnoöpqrsştuüûvwxyz';

/// Türkçe sıralama; sayılar değerine göre dizilir ("106" < "2008").
int _compare(String a, String b) {
  final number = RegExp(r'^\d+');
  final na = int.tryParse(number.stringMatch(a) ?? '');
  final nb = int.tryParse(number.stringMatch(b) ?? '');

  if (na != null && nb != null && na != nb) return na.compareTo(nb);

  List<int> key(String text) => [
    for (final char in text.replaceAll('İ', 'i').replaceAll('I', 'ı').toLowerCase().split(''))
      _alphabet.contains(char) ? 100 + _alphabet.indexOf(char) : char.codeUnitAt(0) % 100,
  ];

  final ka = key(a);
  final kb = key(b);

  for (var i = 0; i < ka.length && i < kb.length; i++) {
    if (ka[i] != kb[i]) return ka[i].compareTo(kb[i]);
  }

  return ka.length.compareTo(kb.length);
}

/// Kayıtlı değer listede yoksa (eski kayıt) kaybolmasın diye başa eklenir.
List<String> _keep(List<String> list, String? current) =>
    current != null && current.isNotEmpty && !list.contains(current) ? [current, ...list] : list;

Map<String, List<String>> _groupsOf(String brand) =>
    (_catalog[brand] ?? const {}).map((palette, models) => MapEntry(palette, models.split(', ')));

List<String> brandOptions([String? current]) => _keep([..._catalog.keys.toList()..sort(_compare), otherOption], current);

List<String> modelOptions(String? brand, [String? current]) => brand == null
    ? const []
    : _keep([..._groupsOf(brand).values.expand((models) => models).toList()..sort(_compare), otherOption], current);

List<String> colorOptions(String? brand, String? model, [String? current]) {
  if (brand == null || model == null) return const [];

  final palette = _groupsOf(brand).entries.where((e) => e.value.contains(model)).map((e) => e.key).firstOrNull ?? 'car';

  return _keep([..._palettes[palette]!, otherOption], current);
}
