<?php

declare(strict_types=1);

namespace App\Shared\Text;

/**
 * The one English, German and French stop word list: function words plus a few verbs every headline uses ("says",
 * "sagt"). Keyword extraction and the story tokenizer use it. Words that start a proper noun ("new" in "New York",
 * "may", "will") stay out, because keyword extraction drops a phrase whose first word is listed.
 */
final class StopWords
{
    /**
     * @var list<string>
     */
    private const array WORDS = [
        // English
        'the', 'a', 'an', 'in', 'on', 'at', 'for', 'and', 'or', 'but', 'with', 'of', 'to', 'by', 'as', 'is', 'are',
        'was', 'were', 'be', 'been', 'has', 'have', 'had', 'its', 'it', 'this', 'that', 'these', 'those', 'there',
        'here', 'where', 'when', 'what', 'which', 'who', 'whom', 'how', 'why', 'not', 'yet', 'also', 'some', 'any',
        'all', 'each', 'every', 'many', 'much', 'more', 'most', 'other', 'another', 'such', 'both', 'few', 'several',
        'after', 'before', 'while', 'since', 'until', 'during', 'about', 'from', 'into', 'onto', 'without',
        'between', 'through', 'under', 'over', 'above', 'below', 'our', 'their', 'his', 'her', 'your', 'they', 'them',
        'she', 'him', 'you', 'than', 'then', 'out', 'off', 'can', 'could', 'would', 'should', 'does', 'did', 'just',
        'still', 'amid', 'against', 'according', 'however', 'meanwhile', 'furthermore', 'moreover', 'although',
        'despite', 'instead', 'rather', 'therefore', 'indeed', 'perhaps', 'certainly', 'likely', 'recently',
        'says', 'said', 'say', 'now',
        // German
        'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einer', 'eines', 'einem', 'einen', 'und', 'oder',
        'aber', 'von', 'vom', 'zu', 'zum', 'zur', 'für', 'mit', 'auf', 'aus', 'bei', 'nach', 'seit', 'über', 'unter',
        'vor', 'gegen', 'ohne', 'durch', 'um', 'ist', 'sind', 'war', 'waren', 'wird', 'werden', 'wurde', 'wurden',
        'hat', 'haben', 'hatte', 'sein', 'nicht', 'noch', 'auch', 'nur', 'schon', 'wie', 'wer', 'wo', 'wann',
        'warum', 'sich', 'sie', 'ihr', 'ihre', 'ihren', 'seine', 'seinen', 'dass', 'als', 'wenn', 'weil',
        'doch', 'mehr', 'beim', 'bis', 'kann', 'soll', 'muss', 'sagt', 'laut', 'neue', 'neuen', 'neuer',
        'weiter', 'weitere', 'weiteren', 'weiterer', 'immer', 'jetzt', 'bereits', 'wieder', 'mehrere', 'sowie', 'heute',
        // French
        'le', 'la', 'les', 'un', 'une', 'du', 'de', 'et', 'ou', 'mais', 'dans', 'sur', 'pour', 'par', 'avec',
        'sans', 'sous', 'chez', 'entre', 'vers', 'après', 'avant', 'est', 'sont', 'été', 'être', 'avoir', 'ont',
        'qui', 'que', 'quoi', 'dont', 'où', 'pas', 'plus', 'ses', 'sa', 'leur', 'leurs', 'cette', 'ces', 'aux',
        'au', 'il', 'elle', 'ils', 'elles', 'nous', 'vous', 'comme', 'selon', 'contre',
    ];

    /**
     * @var array<string, int>|null
     */
    private static ?array $set = null;

    /**
     * Whether $word (any case) is a stop word.
     */
    public static function contains(string $word): bool
    {
        self::$set ??= array_flip(self::WORDS);

        return isset(self::$set[mb_strtolower($word)]);
    }
}
