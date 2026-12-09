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
        'fever_mild' => ['Fever, cause unclear'],
        'cold_cough_no_sob' => ['Common cold', 'Influenza', 'COVID-19'],
        'headache_mild_moderate' => ['Tension headache', 'Migraine'],
        'minor_wound_no_infection' => ['Minor cut or abrasion'],
        'diarrhea_mild_no_dehydration' => ['Viral gastroenteritis', 'Foodborne illness'],
        'muscle_pain_post_exertion' => ['Muscle strain'],
        'fever_persistent' => ['Persistent fever, cause unclear'],
        'cough_persistent' => ['Pulmonary tuberculosis'],
        'diarrhea_mild_dehydration' => ['Dehydration', 'Viral gastroenteritis'],
        'elevated_bp_mild_stable' => ['Elevated blood pressure reading'],
        'wound_early_infection' => ['Cellulitis'],
        'spotting_first_trimester_mild' => ['Early pregnancy spotting, cause unclear'],
        'animal_bite_stable' => ['Animal bite wound'],
        'excessive_thirst_urination' => ['Diabetes mellitus'],
        'difficulty_breathing' => ['Asthma', 'Pneumonia'],
        'abdominal_pain_severe_rigidity' => ['Peritonitis'],
        'vaginal_bleeding_heavy_pregnancy' => ['Heavy bleeding in pregnancy, cause unclear'],
        'seizure_loss_of_consciousness' => ['Seizure or loss of consciousness, cause unclear'],
        'allergic_reaction_severe' => ['Anaphylaxis'],
        'bleeding_severe_uncontrolled' => ['Severe bleeding from injury'],
        'fever_high_stiff_neck_altered_consciousness' => ['Meningitis'],
        'abdominal_pain_ordinary' => ['Abdominal pain, cause unclear'],
        'nausea_vomiting' => ['Viral gastroenteritis', 'Foodborne illness'],
        'heartburn_acid_reflux' => ['Gastroesophageal reflux'],
        'constipation' => ['Constipation'],
        'blood_in_stool' => ['Gastrointestinal bleeding'],
        'sore_throat' => ['Common cold', 'Strep throat'],
        'runny_blocked_nose' => ['Common cold', 'Allergic rhinitis'],
        'ear_pain_discharge' => ['Middle ear infection', 'Outer ear infection'],
        'toothache_swollen_gums' => ['Dental abscess', 'Tooth decay'],
        'red_itchy_eyes' => ['Conjunctivitis', 'Allergic conjunctivitis'],
        'skin_rash_itching' => ['Contact dermatitis', 'Eczema'],
        'boil_abscess' => ['Skin abscess'],
        'burns' => ['Burn injury'],
        'sprain_joint_injury' => ['Joint sprain or injury'],
        'back_pain' => ['Muscle strain'],
        'joint_pain_swelling' => ['Osteoarthritis', 'Gout'],
        'painful_urination' => ['Urinary tract infection', 'Urethritis'],
        'dizziness_fainting' => ['Dehydration', 'Low blood pressure'],
        'palpitations' => ['Arrhythmia'],
        'numbness_tingling' => ['Peripheral neuropathy', 'Nerve compression'],
        'swollen_feet_legs' => ['Venous insufficiency', 'Heart failure'],
        'tiredness_weakness' => ['Anemia', 'Hypothyroidism'],
        'fever_with_rash_or_bleeding' => ['Dengue'],
        'insect_sting' => ['Local allergic reaction'],
        'snake_bite' => ['Snakebite injury'],
        'stroke_signs' => ['Stroke'],
        'chest_pain_severe_radiating' => ['Angina', 'Heart attack'],
        'chest_pain_unspecified' => ['Chest pain, cause unclear'],
        'vaginal_discharge_itching' => ['Vaginal yeast infection', 'Bacterial vaginosis'],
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
}
