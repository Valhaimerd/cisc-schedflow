<?php

namespace App\Scheduling\Tuki;

class SmallTalk
{
    private const GREETINGS = 'hi|hello|hey|good (?:morning|afternoon|evening)|magandang (?:umaga|hapon|gabi)';

    private const ANIMALS = 'lizards?|geckos?|(?:mga )?(?:butiki|tuko)';

    public function __construct(private Handbook $handbook) {}

    public static function stripLeadingGreeting(string $text): string
    {
        $prefix = '/\A\s*(?:'.self::GREETINGS.')(?:[ \t]+(?:tuki|po))*[ \t]*(?:[,:.!–—-]+|\r?\n)\s*([\p{L}\p{N}].*)\z/isu';
        if (preg_match($prefix, $text, $match) && ! preg_match('/\A(?:tuki|po)(?: (?:tuki|po))*\z/u', self::words($match[1]))) {
            return $match[1];
        }

        return $text;
    }

    public function reply(string $text, ?string $languagePreference, array $previous, string $view): ?array
    {
        $words = self::words($text);
        $phrase = trim(preg_replace('/(?:\b(?:tuki|po)\b\s*)+/u', '', $words));
        $language = $this->language($words, $languagePreference);
        $voice = $this->handbook->entries('voice');
        $caps = $this->handbook->entries('capabilities');
        $last = $previous['metadata']['companion'] ?? [];
        $reply = match (true) {
            (bool) preg_match('/^(?:which parts of schedflow can you help (?:me )?with|what(?: else)? (?:do you know|can you handle)|what are your (?:skills|features)|ano pa ang kaya mo)$/u', $phrase) => 'capabilities',
            (bool) preg_match('/^(?:long day|rough day|pagod(?: na)? ako)$/u', $phrase) => 'break',
            (bool) preg_match('/^(?:full list|list (?:all |your )?(?:the )?(?:features|capabilities)|what else can you do)$/u', $phrase) => 'all',
            (bool) preg_match('/^(?:that (?:didnt|doesnt) answer (?:me|my question)|you missed my question)$/u', $phrase) => 'repetition',
            (bool) preg_match('/\A(?:'.self::GREETINGS.')\z/u', $phrase) => 'greeting',
            (bool) preg_match('/\A(?:how are you|how are you doing|hows it going|kumusta(?: ka)?|kamusta(?: ka)?)\z/u', $phrase) => 'check-in',
            (bool) preg_match('/\A(?:thanks(?: a lot)?|thank you(?: so much)?|salamat(?: nang marami)?|maraming salamat)\z/u', $phrase) => 'thanks',
            (bool) preg_match('/\A(?:bye|goodbye|good night|see you(?: later)?|ingat|hanggang sa muli|paalam)\z/u', $phrase) => 'farewell',
            (bool) preg_match('/\A(?:who are you|whats your name|what is your name|sino ka|anong pangalan mo)\z/u', $phrase) => 'identity',
            (bool) preg_match('/\A(?:what (?:can|could) you (?:do|help(?: me)? with)|how can you help(?: me)?|what are you capable off?|ano(?:ng| ang) (?:kaya mong gawin|maitutulong mo))\z/u', $phrase) => 'capabilities',
            (bool) preg_match('/\A(?:you (?:keep |are )?(?:repeat(?:ing|ed)?|say(?:ing)?)|why (?:are you|do you keep) repeating) (?:yourself|(?:the )?same (?:words?|thing|answer))(?: (?:again|xd|lol))*\z/u', $phrase) => 'repetition',
            default => null,
        };
        if ($reply !== null) {
            $fullList = config('tuki.worker_available') ? 'all' : 'web';
            $example = config('tuki.worker_available') ? 'feedback' : 'card-feedback';
            $content = match ($reply) {
                'capabilities' => $view === 'published' ? $caps['view'][$language] : $caps['capabilities'][$language].' '.$caps['example'][$language],
                'all' => $caps[$view === 'published' ? 'view' : $fullList][$language],
                'repetition' => ($last['topic'] ?? '') === 'capabilities' ? $caps[$view === 'published' ? 'view-feedback' : $example][$language] : $voice['repetition'][$language],
                default => $voice[$reply][$language],
            };

            return ['content' => $content, 'companion' => ['topic' => $reply]];
        }

        $scope = ['content' => $this->scope($language, $previous['content'] ?? null), 'companion' => ['topic' => 'scope']];
        if (preg_match('/\A(?:whats|what is|hows|how is|tell me|show me)(?: about)? (?:the )?(?:weather|forecast|latest news)\b/u', $phrase)
            && ! $this->mentionsScheduling($phrase)) {
            return $scope;
        }

        $another = ($last['topic'] ?? '') === 'facts' && preg_match('/^(?:another(?: one)?(?: pa)?|one more|isa pa|next(?: fact)?|may isa ka pang kuwento tungkol sa tuko)$/u', $phrase);
        $break = preg_match('/^(?:(?:give me|lets take|i could use) a gecko break|i meant (?:lizards|geckos)(?: not classes)?|gecko break)$/u', $phrase);

        return $this->animalReply($another || $break ? 'gecko facts' : $phrase, $language, $scope, $another ? ($last['seen'] ?? []) : []);
    }

    public function scopeReply(string $text, ?string $languagePreference, ?string $previousReply = null): string
    {
        return $this->scope($this->language(self::words($text), $languagePreference), $previousReply);
    }

    private function scope(string $language, ?string $previousReply): string
    {
        $voice = $this->handbook->entries('voice');
        $reply = in_array($previousReply, $voice['scope'], true) ? 'clarify' : 'scope';

        return $voice[$reply][$language];
    }

    private function animalReply(string $text, string $language, array $scope, array $seen): ?array
    {
        if (! preg_match('/\b(?:'.self::ANIMALS.')\b/u', $text) || $this->mentionsScheduling($text)) {
            return null;
        }

        $general = preg_match('/\A(?:(?:tell me about|talk about|kuwento tungkol sa) (?:'.self::ANIMALS.')|(?:'.self::ANIMALS.')|(?:(?:give me|tell me|share)(?: a| one)? )?(?:random |fun )?(?:(?:'.self::ANIMALS.') facts?|facts? about (?:'.self::ANIMALS.')))\z/u', $text);
        $question = preg_match('/\A(?:what|which|how|why|can|do|does|are|when|tell me|give me|paano|bakit|ano|puwede|pwede)\b/u', $text);
        if (! $general && ! $question) {
            return null;
        }

        if (preg_match('/\b(?:medicine|medication|dose|treat|treatment|sick|injured|vet|pet care|feed|feeding|alaga|pakain|gamutin|gamot)\b/u', $text)) {
            return $scope;
        }

        $facts = $this->handbook->entries('gecko-facts');
        $available = array_diff_key($facts, array_flip($seen));
        $topic = match (true) {
            (bool) preg_match('/\b(?:climb\w*|walls?|ceilings?|setae|toe pads?|dingding|kumapit|umakyat)\b/u', $text) => 'climbing',
            (bool) preg_match('/\b(?:tails?|regrow\w*|buntot)\b/u', $text) => 'tails',
            (bool) preg_match('/\b(?:sounds?|calls?|chirp\w*|noises?|vocal\w*|tunog|humuni)\b/u', $text) => 'calls',
            (bool) preg_match('/\b(?:nocturnal|diurnal|night|daylight|active|gabi|araw)\b/u', $text) => 'activity',
            default => $general && $available ? array_rand($available) : null,
        };

        if ($topic === null) {
            return $general ? ['content' => $this->handbook->entries('voice')['exhausted'][$language],
                'companion' => ['topic' => 'facts', 'seen' => $seen]] : $scope;
        }

        return ['content' => $facts[$topic][$language], 'companion' => ['topic' => 'facts', 'fact' => $topic,
            'seen' => array_values(array_unique([...$seen, $topic]))]];
    }

    private function mentionsScheduling(string $words): bool
    {
        return (bool) preg_match('/\b(?:classes?|courses?|lectures?|instructors?|venues?|bookings?|semesters?|timetables?|proposals?|subjects?|sections?|exams?|quizzes?|publish|editor mode|[a-z]{2,9} ?\d{1,3}[a-z]?)\b/u', $words);
    }

    private function language(string $words, ?string $preference): string
    {
        if (in_array($preference, ['en', 'fil', 'mix'], true)) {
            return $preference;
        }
        if (preg_match('/\b(?:kumusta|kamusta|magandang|salamat|ingat|paalam|sino|anong|gawin|maitutulong|po|butiki|tuko|paano|bakit|pwede|puwede)\b/u', $words)) {
            return preg_match('/\b(?:hi|hello|hey|thanks|thank|bye|lizards?|geckos?|fact)\b/u', $words) ? 'mix' : 'fil';
        }

        return 'en';
    }

    private static function words(string $message): string
    {
        $text = mb_strtolower(str_replace(['’', "'"], '', $message));

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }
}
