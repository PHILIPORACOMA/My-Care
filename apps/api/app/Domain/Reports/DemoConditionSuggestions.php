<?php

namespace App\Domain\Reports;

use App\Models\TriageSession;

/**
 * Unreviewed demonstration associations from public medical references.
 * These are possible conditions, never diagnoses or triage inputs.
 */
final class DemoConditionSuggestions
{
    private const BY_SYMPTOM = [
        'fever_mild' => ['Fever, cause unclear', 'Common cold', 'Influenza', 'Urinary tract infection'],
        'cold_cough_no_sob' => ['Common cold', 'Influenza', 'COVID-19', 'Acute bronchitis', 'Allergic rhinitis'],
        'headache_mild_moderate' => ['Tension headache', 'Migraine', 'Sinusitis', 'Dehydration'],
        'minor_wound_no_infection' => ['Minor cut or abrasion'],
        'diarrhea_mild_no_dehydration' => ['Viral gastroenteritis', 'Foodborne illness', 'Parasitic intestinal infection', 'Irritable bowel syndrome'],
        'muscle_pain_post_exertion' => ['Muscle strain', 'Muscle overuse soreness', 'Muscle cramps'],
        'fever_persistent' => ['Persistent fever, cause unclear', 'Typhoid fever', 'Dengue', 'Urinary tract infection', 'Pulmonary tuberculosis'],
        'cough_persistent' => ['Pulmonary tuberculosis', 'Chronic bronchitis', 'Asthma', 'Gastroesophageal reflux', 'Postnasal drip'],
        'diarrhea_mild_dehydration' => ['Dehydration', 'Viral gastroenteritis', 'Foodborne illness'],
        'elevated_bp_mild_stable' => ['Elevated blood pressure reading', 'Hypertension', 'White coat hypertension'],
        'wound_early_infection' => ['Cellulitis', 'Wound infection', 'Skin abscess', 'Impetigo'],
        'spotting_first_trimester_mild' => ['Early pregnancy spotting, cause unclear', 'Implantation bleeding', 'Cervical irritation', 'Threatened miscarriage', 'Ectopic pregnancy'],
        'animal_bite_stable' => ['Animal bite wound', 'Rabies exposure', 'Wound infection'],
        'excessive_thirst_urination' => ['Diabetes mellitus', 'Dehydration', 'Urinary tract infection', 'Diabetes insipidus'],
        'difficulty_breathing' => ['Asthma', 'Pneumonia', 'Chronic obstructive pulmonary disease', 'Heart failure', 'Anaphylaxis'],
        'abdominal_pain_severe_rigidity' => ['Peritonitis', 'Appendicitis', 'Perforated peptic ulcer', 'Bowel obstruction'],
        'vaginal_bleeding_heavy_pregnancy' => ['Heavy bleeding in pregnancy, cause unclear', 'Miscarriage', 'Placenta previa', 'Placental abruption', 'Ectopic pregnancy'],
        'seizure_loss_of_consciousness' => ['Seizure or loss of consciousness, cause unclear', 'Epilepsy', 'Fainting (syncope)', 'Low blood sugar', 'Stroke'],
        'allergic_reaction_severe' => ['Anaphylaxis', 'Food allergy', 'Drug allergy', 'Insect sting allergy'],
        'bleeding_severe_uncontrolled' => ['Severe bleeding from injury'],
        'fever_high_stiff_neck_altered_consciousness' => ['Meningitis', 'Encephalitis', 'Sepsis'],
        'abdominal_pain_ordinary' => ['Abdominal pain, cause unclear', 'Indigestion', 'Gastritis', 'Constipation', 'Viral gastroenteritis'],
        'nausea_vomiting' => ['Viral gastroenteritis', 'Foodborne illness', 'Gastritis', 'Pregnancy-related nausea'],
        'heartburn_acid_reflux' => ['Gastroesophageal reflux', 'Gastritis', 'Peptic ulcer', 'Indigestion'],
        'constipation' => ['Constipation', 'Irritable bowel syndrome', 'Hypothyroidism', 'Medication side effect'],
        'blood_in_stool' => ['Gastrointestinal bleeding', 'Hemorrhoids', 'Anal fissure', 'Peptic ulcer'],
        'sore_throat' => ['Common cold', 'Strep throat', 'Influenza', 'Tonsillitis'],
        'runny_blocked_nose' => ['Common cold', 'Allergic rhinitis', 'Sinusitis', 'Influenza'],
        'ear_pain_discharge' => ['Middle ear infection', 'Outer ear infection', 'Earwax blockage', 'Ruptured eardrum'],
        'toothache_swollen_gums' => ['Dental abscess', 'Tooth decay', 'Gingivitis', 'Periodontitis'],
        'red_itchy_eyes' => ['Conjunctivitis', 'Allergic conjunctivitis', 'Dry eye', 'Blepharitis'],
        'skin_rash_itching' => ['Contact dermatitis', 'Eczema', 'Fungal skin infection', 'Scabies', 'Hives'],
        'boil_abscess' => ['Skin abscess', 'Folliculitis', 'Cellulitis'],
        'burns' => ['Burn injury'],
        'sprain_joint_injury' => ['Joint sprain or injury', 'Bone fracture', 'Joint dislocation'],
        'back_pain' => ['Muscle strain', 'Herniated disc', 'Sciatica', 'Kidney stones'],
        'joint_pain_swelling' => ['Osteoarthritis', 'Gout', 'Rheumatoid arthritis', 'Bursitis'],
        'painful_urination' => ['Urinary tract infection', 'Urethritis', 'Kidney stones', 'Sexually transmitted infection'],
        'dizziness_fainting' => ['Dehydration', 'Low blood pressure', 'Anemia', 'Low blood sugar', 'Vertigo'],
        'palpitations' => ['Arrhythmia', 'Anxiety', 'Anemia', 'Hyperthyroidism'],
        'numbness_tingling' => ['Peripheral neuropathy', 'Nerve compression', 'Diabetes mellitus', 'Vitamin B12 deficiency'],
        'swollen_feet_legs' => ['Venous insufficiency', 'Heart failure', 'Kidney disease', 'Liver disease', 'Deep vein thrombosis'],
        'tiredness_weakness' => ['Anemia', 'Hypothyroidism', 'Diabetes mellitus', 'Depression'],
        'fever_with_rash_or_bleeding' => ['Dengue', 'Measles', 'Leptospirosis'],
        'insect_sting' => ['Local allergic reaction', 'Cellulitis'],
        'snake_bite' => ['Snakebite injury', 'Snake envenomation'],
        'stroke_signs' => ['Stroke', 'Transient ischemic attack', 'Low blood sugar'],
        'chest_pain_severe_radiating' => ['Angina', 'Heart attack', 'Aortic dissection', 'Pulmonary embolism'],
        'chest_pain_unspecified' => ['Chest pain, cause unclear', 'Muscle strain', 'Gastroesophageal reflux', 'Angina', 'Anxiety'],
        'vaginal_discharge_itching' => ['Vaginal yeast infection', 'Bacterial vaginosis', 'Trichomoniasis'],
    ];

    /** @return list<string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::BY_SYMPTOM as $conditions) {
            foreach ($conditions as $label) {
                $labels[$label] = true;
            }
        }

        return array_keys($labels);
    }

    /** @return list<string> */
    public static function forSession(TriageSession $session): array
    {
        return array_keys(self::evidenceForSession($session));
    }

    /** @return array<string, list<string>> Label to supporting positive codes. */
    public static function evidenceForSession(TriageSession $session): array
    {
        return self::evidenceForCodes($session->symptoms
            ->reject(fn ($symptom) => $symptom->negated)
            ->map(fn ($symptom) => $symptom->symptomCode?->code)
            ->filter()
            ->values()
            ->all());
    }

    /** @param list<string> $codes
     *  @return array<string, list<string>> Label to supporting positive codes.
     */
    public static function evidenceForCodes(array $codes): array
    {
        $suggestions = [];
        foreach (array_unique($codes) as $code) {
            foreach (self::BY_SYMPTOM[$code] ?? [] as $label) {
                $suggestions[$label][] = $code;
            }
        }

        return $suggestions;
    }

    /**
     * Symptom-match share: each positive code that lists a condition counts as
     * one match, and a condition's percent is its matches divided by all
     * matches across every candidate. It is arithmetic over the catalog, not a
     * calibrated probability, and the same codes always give the same numbers.
     *
     * @param list<string> $codes
     * @return array<string, array{matchedCount: int, matchPercent: int}> Sorted by matches, then catalog order.
     */
    public static function matchScores(array $codes): array
    {
        $evidence = self::evidenceForCodes($codes);
        $total = array_sum(array_map('count', $evidence));
        if ($total === 0) {
            return [];
        }

        // Plain rounding keeps equal matches equal; the total may be 99 to 101.
        $position = array_flip(array_keys($evidence));
        $scores = [];
        foreach ($evidence as $label => $matched) {
            $scores[$label] = ['matchedCount' => count($matched), 'matchPercent' => (int) round(count($matched) * 100 / $total)];
        }
        uksort($scores, fn (string $a, string $b) => $scores[$b]['matchedCount'] <=> $scores[$a]['matchedCount'] ?: $position[$a] <=> $position[$b]);

        return $scores;
    }
}
