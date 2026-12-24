<?php
/**
 * Controller/event/ChatFaq.php — 3am Win without AI (A6.10): when no AI model answers, the question is recognised by its
 * keywords (English, French, Arabic, Darija) and answered with the data of the site, in the language of the question.
 * Also gives the texts the assistant itself writes in 3 languages (buttons, refusals).
 */
require_once __DIR__ . '/../TranslationController.php';
require_once __DIR__ . '/Geo.php';

class ChatFaq
{
    /** Subjects, in the order they are tested. The same names are used by the AI (statistics of the back office). */
    public const INTENTS = [
        'complaint' => 'Reclamations', 'points' => 'Points and badges', 'weather' => 'Weather', 'proposal' => 'Proposals and votes',
        'waitlist' => 'Waiting list', 'rules' => 'Why an action is refused', 'ticket' => 'Ticket, calendar', 'search' => 'Find an event',
        'other' => 'Other modules', 'help' => 'How the site works', 'offtopic' => 'Off topic', 'badword' => 'Inappropriate words',
    ];
    private const KEYWORDS = [
        'complaint' => 'reclam|réclam|complain|plainte|شكاي|شكوى|بلاغ|chkeya|chkaya',
        'points'    => 'points?\b|badge|leaderboard|classement|نقاط|نقاطي|شارة|شارات|ترتيب|n9at',
        'weather'   => 'weather|rain|météo|meteo|pluie|طقس|مطر|الجو|ta9s|chta',
        'proposal'  => 'propos|\bidea|idée|idee|\bvot|اقتراح|نقترح|اقترح|فكرة|تصويت|n9tarah|fekra',
        'waitlist'  => 'waiting|attente|انتظار|intidhar',
        'rules'     => '\bwhy\b|pourquoi|لماذا|علاش|3lech|3lach|can.?t i|refus',
        'ticket'    => 'ticket|billet|calend|agenda|تذكرة|تسكرة|رزنامة|certificat',
        'search'    => 'event|événement|evenement|évènement|réunion|reunion|meeting|consultation|opening|inaugur|فعالي|حدث|أحداث|اجتماع|استشار|افتتاح|near me|près de|pres de|قريب|9rib|places? left|places? rest|today|tomorrow|aujourd|demain|اليوم|غدوة|غدا|lyoum|ghodwa',
        'other'     => 'job|emploi|travail|خدمة|عمل|khedma|transport|\bbus\b|metro|métro|train|louage|كار|project|projet|مشروع|مشاريع|news|actualité|أخبار',
    ];

    private const T = [
        'auto'     => ['en' => 'Automatic answer: the AI is not answering right now.', 'fr' => 'Réponse automatique : l\'IA ne répond pas pour le moment.', 'ar' => 'إجابة آلية: الذكاء الاصطناعي لا يجيب حاليا.'],
        'badword'  => ['en' => 'I prefer to talk politely. Ask me again without insults and I will help you gladly.', 'fr' => 'Je préfère qu\'on reste polis. Reposez votre question sans insultes et je vous aide avec plaisir.', 'ar' => 'خلينا نحكيو بأدب. عاود اسأل من غير كلام خايب ونعاونك بكل سرور.'],
        'register' => ['en' => 'Register', 'fr' => 'S\'inscrire', 'ar' => 'التسجيل'],
        'waitjoin' => ['en' => 'Join the waiting list', 'fr' => 'Liste d\'attente', 'ar' => 'قائمة الانتظار'],
        'ticket'   => ['en' => 'See my ticket', 'fr' => 'Voir mon billet', 'ar' => 'عرض تذكرتي'],
        'calendar' => ['en' => 'Add to my calendar', 'fr' => 'Ajouter à mon agenda', 'ar' => 'أضف إلى رزنامتي'],
        'propose'  => ['en' => 'Propose this idea', 'fr' => 'Proposer cette idée', 'ar' => 'اقترح هذه الفكرة'],
        'complaint' => ['en' => 'To report a problem, use Win Safe: describe it, add a photo, and follow the answer of the agents. [page:reclamations]', 'fr' => 'Pour signaler un problème, utilisez Win Safe : décrivez-le, ajoutez une photo et suivez la réponse des agents. [page:reclamations]', 'ar' => 'للإبلاغ عن مشكل استعمل Win Safe: صف المشكل وأضف صورة وتابع إجابة الأعوان. [page:reclamations]'],
        'proposal' => ['en' => 'You can propose an event: title, place on the map and a date at least 14 days ahead. With enough votes from the citizens, the administration decides. [page:proposals]', 'fr' => 'Vous pouvez proposer un événement : un titre, un lieu sur la carte et une date dans au moins 14 jours. Avec assez de votes, l\'administration décide. [page:proposals]', 'ar' => 'يمكنك اقتراح فعالية: عنوان ومكان على الخريطة وتاريخ بعد 14 يوما على الأقل. بعد عدد كاف من الأصوات تقرر الإدارة. [page:proposals]'],
        'rules'    => ['en' => "A registration can be refused when:\n- it is less than 1 hour before the start (registrations are closed)\n- you already have an event less than 2 hours apart\n- your group is bigger than the event\nIf the event is full, you join the waiting list and get the next free places automatically.", 'fr' => "Une inscription peut être refusée quand :\n- il reste moins d'une heure avant le début (inscriptions fermées)\n- vous avez déjà un événement à moins de 2 heures d'écart\n- votre groupe est plus grand que l'événement\nSi c'est complet, vous passez en liste d'attente et recevez automatiquement les prochaines places libres.", 'ar' => "يمكن رفض التسجيل عندما:\n- تبقى أقل من ساعة على البداية (أغلق التسجيل)\n- لديك فعالية أخرى بفارق أقل من ساعتين\n- مجموعتك أكبر من عدد أماكن الفعالية\nإذا اكتملت الأماكن تدخل قائمة الانتظار وتحصل آليا على أول الأماكن الشاغرة."],
        'other'    => ['en' => 'You will find it here: [page:jobs] · [page:transport] · [page:projects] · [page:news]', 'fr' => 'Vous trouverez cela ici : [page:jobs] · [page:transport] · [page:projects] · [page:news]', 'ar' => 'تجد ذلك هنا: [page:jobs] · [page:transport] · [page:projects] · [page:news]'],
        'help'     => ['en' => 'I can find an event, tell you how many places are left, your position on a waiting list, the weather, or your points. All the events: [page:events] · [page:events_map]', 'fr' => 'Je peux trouver un événement, vous dire les places restantes, votre position en liste d\'attente, la météo ou vos points. Tous les événements : [page:events] · [page:events_map]', 'ar' => 'يمكنني أن أجد لك فعالية وأخبرك بالأماكن المتبقية وترتيبك في قائمة الانتظار والطقس ونقاطك. كل الفعاليات: [page:events] · [page:events_map]'],
        'login'    => ['en' => 'Log in to see your own registrations and points: [page:login]', 'fr' => 'Connectez-vous pour voir vos inscriptions et vos points : [page:login]', 'ar' => 'سجل الدخول لترى تسجيلاتك ونقاطك: [page:login]'],
        'found'    => ['en' => 'Here is what I found:', 'fr' => 'Voici ce que j\'ai trouvé :', 'ar' => 'هذا ما وجدته:'],
        'none'     => ['en' => 'I found no event for this request. All the events: [page:events]', 'fr' => 'Je n\'ai trouvé aucun événement pour cette demande. Tous les événements : [page:events]', 'ar' => 'لم أجد أي فعالية لهذا الطلب. كل الفعاليات: [page:events]'],
        'left'     => ['en' => 'places left: ', 'fr' => 'places restantes : ', 'ar' => 'الأماكن المتبقية: '],
        'full'     => ['en' => 'full, waiting list', 'fr' => 'complet, liste d\'attente', 'ar' => 'اكتملت الأماكن، قائمة انتظار'],
        'closed'   => ['en' => 'registrations closed', 'fr' => 'inscriptions fermées', 'ar' => 'أغلق التسجيل'],
        'position' => ['en' => 'your position on the waiting list: ', 'fr' => 'votre position en liste d\'attente : ', 'ar' => 'ترتيبك في قائمة الانتظار: '],
        'nowait'   => ['en' => 'You are not on any waiting list. Your registrations: [page:events]', 'fr' => 'Vous n\'êtes sur aucune liste d\'attente. Vos inscriptions : [page:events]', 'ar' => 'لست في أي قائمة انتظار. تسجيلاتك: [page:events]'],
        'noplace'  => ['en' => 'You have no place to an upcoming event yet: [page:events]', 'fr' => 'Vous n\'avez pas encore de place à un événement à venir : [page:events]', 'ar' => 'ليس لديك مكان في فعالية قادمة بعد: [page:events]'],
        'noweather' => ['en' => 'The forecast is checked 48 hours before each outdoor event. Nothing to announce for now.', 'fr' => 'La météo est vérifiée 48 heures avant chaque événement en plein air. Rien à annoncer pour le moment.', 'ar' => 'يتم التثبت من الطقس قبل 48 ساعة من كل فعالية في الهواء الطلق. لا شيء للإعلان حاليا.'],
        'points'   => ['en' => 'Your points: ', 'fr' => 'Vos points : ', 'ar' => 'نقاطك: '],
    ];

    public static function text(string $key, string $lang): string
    {
        return self::T[$key][$lang] ?? self::T[$key]['en'];
    }

    /** en / fr / ar; Darija in Latin letters (3andi, 9adech, chnowa) is Arabic. */
    public static function language(string $q): string
    {
        if (preg_match('/\b(?:\pL+[37925]\pL*|[3795]\pL{2,}|chnowa|chnia|chkoun|win|kifech|kifach|waqtech|famma|nheb|barcha|aslema|3aslema)\b/ui', $q) && !preg_match('/\p{Arabic}/u', $q)
            && !preg_match('/^win (event|jobs?|news|safe|project|transport)/i', $q)) {
            return 'ar';
        }
        $lang = TranslationController::detect($q);
        return $lang === 'en' && preg_match('/\b(quel(le)?s?|combien|où|comment|est-ce|quand|événements?|météo|points? ai-je|cherche|je|moi|mes|mon|vous|pour|dans|les|des|une|inscri\w*|veux|merci|bonjour|salut)\b/ui', $q) ? 'fr' : $lang;
    }

    public static function intent(string $q): string
    {
        foreach (self::KEYWORDS as $intent => $re) {
            if (preg_match('/' . $re . '/ui', $q)) {
                return $intent;
            }
        }
        return 'help';
    }

    /**
     * @param EventModel[] $events upcoming · $mine event id => ParticipationModel · $points null for a visitor
     * @param array $distances event id => km
     * @return array [answer with [tags], subject, answered?]
     */
    public static function answer(string $q, string $lang, array $events, array $mine, ?int $points, array $distances): array
    {
        $t = fn(string $k) => self::text($k, $lang);
        $intent = self::intent($q);
        switch ($intent) {
            case 'points':
                return [$points === null ? $t('login') : $t('points') . $points . '. [page:account] · [page:leaderboard]', $intent, true];
            case 'waitlist':
                if ($points === null) {
                    return [$t('login'), $intent, true];
                }
                $rows = array_filter($mine, fn($p) => $p->getStatus() === 'WAITLIST' && !$p->eventStarted());
                return [$rows ? implode("\n", array_map(fn($p) => '- [event:' . $p->getEventId() . '] · ' . $t('position') . $p->getWaitPosition(), $rows)) : $t('nowait'), $intent, true];
            case 'ticket':
                $rows = array_filter($mine, fn($p) => $p->hasTicket() && !$p->eventStarted());
                return [$points === null ? $t('login') : ($rows ? implode("\n", array_map(fn($p) => '- [event:' . $p->getEventId() . '][ticket:' . $p->getEventId() . '][calendar:' . $p->getEventId() . ']', array_slice($rows, 0, 2))) : $t('noplace')), $intent, true];
            case 'weather':
                $rows = array_filter($events, fn($e) => (bool) $e->getWeather());
                return [$rows ? implode("\n", array_map(fn($e) => '- [event:' . $e->getId() . '] · ' . date('d/m H:i', $e->startsAt()) . ' · ' . $e->weatherIcon() . ' ' . $e->getWeather()['temp'] . '°C, '
                    . $e->getWeather()['rain'] . ' mm, ' . $e->getWeather()['wind'] . ' km/h', array_slice($rows, 0, 4))) : $t('noweather'), $intent, true];
            case 'search':
                $rows = self::search($q, $events, $distances);
                return [$rows ? $t('found') . "\n" . implode("\n", array_map(fn($e) => '- [event:' . $e->getId() . '] · ' . date('d/m H:i', $e->startsAt()) . ' · ' . $e->getPlace()
                    . (isset($distances[$e->getId()]) ? ' (' . $distances[$e->getId()] . ' km)' : '') . ' · '
                    . ['free' => $t('left') . $e->placesLeft(), 'full' => $t('full'), 'closed' => $t('closed')][$e->mapState()], array_slice($rows, 0, 4)))
                    . '[register:' . reset($rows)->getId() . ']' : $t('none'), $intent, true];
            case 'help':
                return [$t('help'), $intent, false];
            default:
                return [$t($intent), $intent, true];
        }
    }

    /** Filters found in the words: type, governorate, day, near me. @return EventModel[] */
    private static function search(string $q, array $events, array $distances): array
    {
        $type = preg_match('/consult|استشار/ui', $q) ? 'CONSULTATION' : (preg_match('/meeting|réunion|reunion|اجتماع/ui', $q) ? 'MEETING' : (preg_match('/opening|inaugur|افتتاح/ui', $q) ? 'OPENING' : ''));
        $day = preg_match('/today|aujourd|اليوم|lyoum/ui', $q) ? date('Y-m-d') : (preg_match('/tomorrow|demain|غدوة|غدا|ghodwa/ui', $q) ? date('Y-m-d', strtotime('+1 day')) : '');
        $gov = '';
        foreach (array_keys(Geo::CENTRES) as $g) {
            if (preg_match('/\b' . preg_quote(preg_replace('/^(Le|La) /', '', $g), '/') . '\b/ui', $q)) {
                $gov = $g;
            }
        }
        $events = array_filter($events, fn($e) => ($type === '' || $e->getType() === $type) && ($day === '' || date('Y-m-d', $e->startsAt()) === $day) && ($gov === '' || $e->getGovernorate() === $gov));
        if (preg_match('/near|près|pres de|proche|قريب|9rib/ui', $q) && $distances) {
            $events = array_filter($events, fn($e) => isset($distances[$e->getId()]));
            usort($events, fn($a, $b) => $distances[$a->getId()] <=> $distances[$b->getId()]);
        }
        return $events;
    }
}
