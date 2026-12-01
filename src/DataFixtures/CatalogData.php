<?php

namespace App\DataFixtures;

/**
 * Œuvres réelles utilisées pour rendre le catalogue de démonstration parlant.
 * [titre, type, [[contributeur, rôle], ...], année, résumé court]
 */
final class CatalogData
{
    public const WORKS = [
        ['Le Petit Prince', 'livre', [['Antoine de Saint-Exupéry', 'auteur']], 1943, 'Un aviateur échoué dans le désert rencontre un petit prince venu d\'une autre planète.'],
        ['L\'Étranger', 'livre', [['Albert Camus', 'auteur']], 1942, 'Meursault, employé de bureau à Alger, traverse la vie avec une indifférence troublante.'],
        ['La Peste', 'livre', [['Albert Camus', 'auteur']], 1947, 'Une épidémie de peste frappe Oran et révèle chacun à lui-même.'],
        ['Les Misérables', 'livre', [['Victor Hugo', 'auteur']], 1862, 'Le destin de Jean Valjean, ancien forçat, dans la France du XIXe siècle.'],
        ['Notre-Dame de Paris', 'livre', [['Victor Hugo', 'auteur']], 1831, 'Quasimodo, Esmeralda et Frollo autour de la cathédrale.'],
        ['Madame Bovary', 'livre', [['Gustave Flaubert', 'auteur']], 1857, 'Emma Bovary rêve d\'une vie romanesque loin de la province.'],
        ['Germinal', 'livre', [['Émile Zola', 'auteur']], 1885, 'Une grève de mineurs dans le Nord de la France.'],
        ['Le Comte de Monte-Cristo', 'livre', [['Alexandre Dumas', 'auteur']], 1844, 'Edmond Dantès, injustement emprisonné, prépare sa vengeance.'],
        ['Les Trois Mousquetaires', 'livre', [['Alexandre Dumas', 'auteur']], 1844, 'D\'Artagnan rejoint Athos, Porthos et Aramis.'],
        ['Vingt mille lieues sous les mers', 'livre', [['Jules Verne', 'auteur']], 1870, 'Le capitaine Nemo et le Nautilus.'],
        ['Le Tour du monde en quatre-vingts jours', 'livre', [['Jules Verne', 'auteur']], 1872, 'Phileas Fogg parie qu\'il fera le tour du monde en 80 jours.'],
        ['Bel-Ami', 'livre', [['Guy de Maupassant', 'auteur']], 1885, 'L\'ascension sociale de Georges Duroy dans le Paris de la presse.'],
        ['Le Rouge et le Noir', 'livre', [['Stendhal', 'auteur']], 1830, 'Julien Sorel, l\'ambition d\'un fils de charpentier.'],
        ['Candide', 'livre', [['Voltaire', 'auteur']], 1759, 'Conte philosophique sur l\'optimisme.'],
        ['La Boîte à merveilles', 'livre', [['Ahmed Sefrioui', 'auteur']], 1954, 'L\'enfance d\'un garçon dans la médina de Fès.'],
        ['Le Pain nu', 'livre', [['Mohamed Choukri', 'auteur'], ['Tahar Ben Jelloun', 'traducteur']], 1973, 'Récit autobiographique d\'une jeunesse misérable dans le Rif et à Tanger.'],
        ['L\'Enfant de sable', 'livre', [['Tahar Ben Jelloun', 'auteur']], 1985, 'Ahmed, huitième fille élevée comme un garçon.'],
        ['La Nuit sacrée', 'livre', [['Tahar Ben Jelloun', 'auteur']], 1987, 'Suite de L\'Enfant de sable, prix Goncourt 1987.'],
        ['Le Passé simple', 'livre', [['Driss Chraïbi', 'auteur']], 1954, 'La révolte d\'un fils contre l\'autorité paternelle.'],
        ['La Civilisation, ma Mère !...', 'livre', [['Driss Chraïbi', 'auteur']], 1972, 'L\'émancipation d\'une mère marocaine.'],
        ['Chanson douce', 'livre', [['Leïla Slimani', 'auteur']], 2016, 'Une nounou parfaite, jusqu\'au drame. Prix Goncourt 2016.'],
        ['Le Pays des autres', 'livre', [['Leïla Slimani', 'auteur']], 2020, 'Mathilde, Alsacienne, suit son mari marocain à Meknès après la guerre.'],
        ['Les Étoiles de Sidi Moumen', 'livre', [['Mahi Binebine', 'auteur']], 2010, 'Des enfants d\'un bidonville de Casablanca.'],
        ['Cent ans de solitude', 'livre', [['Gabriel García Márquez', 'auteur'], ['Claude Durand', 'traducteur']], 1967, 'La saga des Buendía à Macondo.'],
        ['1984', 'livre', [['George Orwell', 'auteur'], ['Amélie Audiberti', 'traducteur']], 1949, 'Big Brother vous regarde.'],
        ['La Ferme des animaux', 'livre', [['George Orwell', 'auteur']], 1945, 'Une fable politique.'],
        ['L\'Alchimiste', 'livre', [['Paulo Coelho', 'auteur'], ['Jean Orecchioni', 'traducteur']], 1988, 'Santiago, berger andalou, part à la recherche d\'un trésor.'],
        ['Le Vieil Homme et la Mer', 'livre', [['Ernest Hemingway', 'auteur']], 1952, 'Un vieux pêcheur cubain affronte un espadon géant.'],
        ['Harry Potter à l\'école des sorciers', 'livre', [['J. K. Rowling', 'auteur'], ['Jean-François Ménard', 'traducteur']], 1997, 'Harry découvre qu\'il est sorcier.'],
        ['Harry Potter et la Chambre des secrets', 'livre', [['J. K. Rowling', 'auteur'], ['Jean-François Ménard', 'traducteur']], 1998, 'Deuxième année à Poudlard.'],
        ['Le Seigneur des anneaux', 'livre', [['J. R. R. Tolkien', 'auteur'], ['Francis Ledoux', 'traducteur']], 1954, 'Frodon doit détruire l\'Anneau unique.'],
        ['Le Hobbit', 'livre', [['J. R. R. Tolkien', 'auteur']], 1937, 'Bilbon Sacquet part à l\'aventure.'],
        ['Sapiens', 'livre', [['Yuval Noah Harari', 'auteur'], ['Pierre-Emmanuel Dauzat', 'traducteur']], 2011, 'Une brève histoire de l\'humanité.'],
        ['L\'Art de la guerre', 'livre', [['Sun Tzu', 'auteur']], -500, 'Traité de stratégie militaire.'],
        ['Les Fleurs du mal', 'livre', [['Charles Baudelaire', 'auteur']], 1857, 'Recueil de poèmes.'],
        ['Le Horla', 'livre', [['Guy de Maupassant', 'auteur']], 1887, 'Nouvelle fantastique.'],
        ['Antigone', 'livre', [['Jean Anouilh', 'auteur']], 1944, 'Réécriture de la tragédie de Sophocle.'],
        ['Le Mythe de Sisyphe', 'livre', [['Albert Camus', 'auteur']], 1942, 'Essai sur l\'absurde.'],
        ['Astérix le Gaulois', 'bd', [['René Goscinny', 'scenariste'], ['Albert Uderzo', 'illustrateur']], 1961, 'Le premier album d\'Astérix.'],
        ['Astérix et Cléopâtre', 'bd', [['René Goscinny', 'scenariste'], ['Albert Uderzo', 'illustrateur']], 1965, 'Astérix en Égypte.'],
        ['Astérix chez les Bretons', 'bd', [['René Goscinny', 'scenariste'], ['Albert Uderzo', 'illustrateur']], 1966, 'Astérix outre-Manche.'],
        ['Tintin au Tibet', 'bd', [['Hergé', 'auteur']], 1960, 'Tintin part à la recherche de Tchang.'],
        ['Objectif Lune', 'bd', [['Hergé', 'auteur']], 1953, 'La préparation de la fusée lunaire.'],
        ['Le Lotus bleu', 'bd', [['Hergé', 'auteur']], 1936, 'Tintin en Chine.'],
        ['Lucky Luke : Les Dalton dans le blizzard', 'bd', [['René Goscinny', 'scenariste'], ['Morris', 'illustrateur']], 1963, 'Les Dalton au Canada.'],
        ['Persepolis', 'bd', [['Marjane Satrapi', 'auteur']], 2000, 'Une enfance en Iran pendant la révolution.'],
        ['L\'Arabe du futur', 'bd', [['Riad Sattouf', 'auteur']], 2014, 'Une jeunesse au Moyen-Orient (1978-1984).'],
        ['Blacksad : Quelque part entre les ombres', 'bd', [['Juan Díaz Canales', 'scenariste'], ['Juanjo Guarnido', 'illustrateur']], 2000, 'Polar animalier.'],
        ['Les Vieux Fourneaux : Ceux qui restent', 'bd', [['Wilfrid Lupano', 'scenariste'], ['Paul Cauuet', 'illustrateur']], 2014, 'Trois amis septuagénaires.'],
        ['One Piece, tome 1', 'bd', [['Eiichirō Oda', 'auteur']], 1997, 'Luffy veut devenir le roi des pirates.'],
        ['Naruto, tome 1', 'bd', [['Masashi Kishimoto', 'auteur']], 1999, 'Un jeune ninja rêve de devenir Hokage.'],
        ['Le Chat, tome 1', 'bd', [['Philippe Geluck', 'auteur']], 1986, 'Le chat philosophe.'],
        ['Gaston, tome 1', 'bd', [['André Franquin', 'auteur']], 1960, 'Les gaffes de Gaston Lagaffe.'],
        ['Le Fabuleux Destin d\'Amélie Poulain', 'dvd', [['Jean-Pierre Jeunet', 'realisateur']], 2001, 'Amélie décide de changer la vie des autres.'],
        ['Intouchables', 'dvd', [['Olivier Nakache', 'realisateur'], ['Éric Toledano', 'realisateur']], 2011, 'Un aristocrate tétraplégique et son aide à domicile.'],
        ['Le Voyage de Chihiro', 'dvd', [['Hayao Miyazaki', 'realisateur']], 2001, 'Chihiro dans le monde des esprits.'],
        ['Mon voisin Totoro', 'dvd', [['Hayao Miyazaki', 'realisateur']], 1988, 'Deux sœurs et un esprit de la forêt.'],
        ['Casablanca', 'dvd', [['Michael Curtiz', 'realisateur']], 1942, 'Rick\'s Café pendant la guerre.'],
        ['Ali Zaoua, prince de la rue', 'dvd', [['Nabil Ayouch', 'realisateur']], 2000, 'Des enfants des rues de Casablanca.'],
        ['Much Loved', 'dvd', [['Nabil Ayouch', 'realisateur']], 2015, 'Marrakech, la nuit.'],
        ['Le Grand Voyage', 'dvd', [['Ismaël Ferroukhi', 'realisateur']], 2004, 'Un père et son fils en route vers La Mecque.'],
        ['Inception', 'dvd', [['Christopher Nolan', 'realisateur']], 2010, 'Voler des idées dans les rêves.'],
        ['Interstellar', 'dvd', [['Christopher Nolan', 'realisateur']], 2014, 'Des explorateurs traversent un trou de ver.'],
        ['Le Roi Lion', 'dvd', [['Roger Allers', 'realisateur'], ['Rob Minkoff', 'realisateur']], 1994, 'Simba, héritier de la savane.'],
        ['La Vie est belle', 'dvd', [['Roberto Benigni', 'realisateur']], 1997, 'Un père protège son fils dans un camp.'],
        ['Les Choristes', 'dvd', [['Christophe Barratier', 'realisateur']], 2004, 'Un surveillant crée une chorale dans un internat.'],
    ];

    public const PUBLISHERS = [
        'livre' => ['Gallimard', 'Folio', 'Le Livre de Poche', 'Flammarion', 'Pocket', 'Points', 'Le Fennec', 'Éditions du Seuil', 'Actes Sud', 'La Croisée des Chemins', 'Hachette'],
        'bd' => ['Dargaud', 'Casterman', 'Dupuis', 'Glénat', 'Delcourt', 'Kana', 'L\'Association', 'Allary'],
        'dvd' => ['StudioCanal', 'Gaumont', 'Pathé', 'Warner Bros', 'Disney', 'Wild Side'],
    ];

    public const FICTIONAL_AUTHORS = [
        'Nadia Benali', 'Youssef El Amrani', 'Claire Moreau', 'Karim Ouazzani', 'Sophie Laurent', 'Hicham Tazi',
        'Fatima Zahra Idrissi', 'Julien Mercier', 'Amina Berrada', 'Thomas Girard', 'Salma Chakir', 'Mehdi Alaoui',
        'Camille Rousseau', 'Omar Bennani', 'Lina Fassi', 'Antoine Dubois', 'Rachid Lahlou', 'Inès Bouzid',
        'Paul Lefèvre', 'Zineb Kettani', 'Marc Fontaine', 'Houda Sbai', 'Nicolas Bernard', 'Meryem Skalli',
    ];

    public const TITLE_WORDS_A = ['Le Silence', 'La Mémoire', 'Les Jardins', 'Le Chant', 'La Route', 'Les Ombres', 'Le Secret', 'La Lumière', 'Les Enfants', 'Le Dernier Été', 'La Maison', 'Le Voyageur', 'Les Portes', 'La Promesse', 'Le Souffle'];
    public const TITLE_WORDS_B = ['de l\'Atlas', 'du désert', 'd\'Agadir', 'de la médina', 'des sables', 'de l\'océan', 'du Souss', 'de minuit', 'des oliviers', 'du phare', 'de Taroudant', 'des montagnes', 'du vent', 'de la mer', 'des étoiles'];
}
