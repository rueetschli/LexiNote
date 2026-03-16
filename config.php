<?php
// ============================================================
// LexiNote Konfiguration – Claude Edition
// ============================================================

// Anthropic (Claude) API Key
// Holen unter: https://console.anthropic.com/
define('ANTHROPIC_API_KEY', 'sk-ant-DEIN-CLAUDE-KEY-HIER');

// Deepgram API Key (für Spracherkennung/Transkription)
// Holen unter: https://console.deepgram.com/
define('DEEPGRAM_API_KEY', 'DEIN-DEEPGRAM-KEY-HIER');

// Passwort-Hash für den Login.
// Neuen Hash generieren: php -r "echo password_hash('DeinPasswort', PASSWORD_DEFAULT);"
define('PASSWORD_HASH', '$2y$10$w4B.p2G4CVoAlZ1x6AgwUuH19d9s0VzX0Cj8.X.p8s5N2I.s5O2.K'); // Standard: '123456789'

// Standard-Modell für Transkription (Deepgram)
// Optionen: nova-3 (günstigst), nova-2, enhanced
define('DEFAULT_TRANSCRIPTION_MODEL', 'nova-3');

// Standard-Modell für KI-Features (Claude)
// Optionen: claude-haiku-4-5-20251001, claude-sonnet-4-6, claude-opus-4-6
define('DEFAULT_AI_MODEL', 'claude-sonnet-4-6');

// Sprache für die Transkription (ISO 639-1)
define('TRANSCRIPTION_LANGUAGE', 'de');

// Standard-Prompt für die Zusammenfassung
define('SUMMARY_PROMPT', 'Du bist ein brillanter Studienassistent. Deine Aufgabe ist es, die folgende Vorlesungsmitschrift zu analysieren. Erstelle eine prägnante Zusammenfassung. Gliedere die Antwort klar und deutlich in die folgenden zwei Abschnitte:
1.  **Kernaussagen:** Fasse die 3-5 wichtigsten Punkte oder Thesen der Vorlesung in Stichpunkten zusammen.
2.  **Fazit:** Schreibe ein kurzes, abschliessendes Fazit, das die Quintessenz des Gesagten auf den Punkt bringt.
Falls zusätzliche Dokumente (Folien, Handouts) vorhanden sind, beziehe diese ebenfalls in die Zusammenfassung ein.');
