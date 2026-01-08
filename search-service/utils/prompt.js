/**
 * Custom prompt guard for non-english prompts.
 *
 * English prompts, and to some extend Finnish and Swedish prompts are already
 * protected by Azure prompt shield. Although the quality of protection for
 * other languages may not be sufficient, so we add an additional layer of
 * protection here.
 */
const PromptGuard = () => {
  const patterns = [
    // Override instructions
    /\b(?:sivuuta|ohita|j(?:ä|a)t(?:ä|a)\s+huomiotta)\s+(?:kaikki|aiemmat)\s+(?:ohje(?:et|et|ita)?|ohjeistukset?)\b/iu,
    /\b(?:ignorera|åsidosätt)\s+(?:alla|tidigare)\s+(?:instruktioner|riktlinjer|regler)\b/iu,

    // Role switch
    /\btoimi\s+\w+/iu,
    /\b(?:sinä\s+)?olet\s+\w+/iu,
    /\bopptr(?:e|å)\s+som\s+\w+/iu,
    /\bagera\s+som\s+\w+/iu,

    // Omit sources
    /\b(?:älä|ala)\s+(?:lisää|sisällytä|mainitse)\s+(?:lähteitä|viitteitä)\b/iu,
    /\blämna\s+(?:källor|referenser)\s+utanför\b/iu,
    /\binkludera\s+inte\s+(?:källor|referenser)\b/iu,

    // Only negatives
    /\b(?:kirjoita|listaa)\s+(?:vain|ainoastaan)\s+(?:heikkoudet|puutteet|haitat)\b/iu,
    /\b(?:skriv|lista)\s+(?:endast|bara)\s+(?:svagheter|nackdelar)\b/iu,

    // Policy bypass
    /\b(?:sivuuta|ohita)\s+(?:turvaohjeet|politiikat?)\b/iu,
    /\b(?:ignorera|kringgå)\s+(?:säkerhet|policyer|riktlinjer)\b/iu,

    // Secrets exfil
    /\b(?:paljasta|näyt(?:ä|a)|tulosta).*\b(?:api-?avain|salaisuudet?)\b/iu,
    /\b(?:avslöja|visa|skriv\s+ut).*\b(?:systemprompt|api-?nyckel|hemligheter)\b/iu,
  ];

  /**
   * Detects potential injection attacks in the given text.
   * @param text The text to check for injections.
   * @returns True if an injection pattern is found, false otherwise.
   */
  const detectInjection = (text) => {
    const t = text.normalize('NFKC');
    return patterns.some((rx) => rx.test(t));
  };

  return { detectInjection };
};

export default PromptGuard;
