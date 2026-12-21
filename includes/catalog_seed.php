<?php
declare(strict_types=1);

/**
 * Starter catalog of common Bangladesh medicines (approximate reference MRPs).
 * Always verify live prices with your pharmacy receipt or on medex.com.bd,
 * or import a full CSV dataset via Admin -> Medicine Catalog.
 */
function seedMedicineCatalogIfEmpty(PDO $pdo): void
{
    try {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM medicine_catalog')->fetchColumn();
        if ($count > 0) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    $rows = [
        // Fever & Pain
        ['Napa', 'Paracetamol', '500mg', 'Tablet', 'Beximco Pharma', 1.20, 'Per tablet'],
        ['Napa Extra', 'Paracetamol + Caffeine', '500mg+65mg', 'Tablet', 'Beximco Pharma', 2.50, 'Per tablet'],
        ['Napa Extend', 'Paracetamol', '665mg', 'Tablet', 'Beximco Pharma', 2.00, 'Per tablet'],
        ['Napa Syrup', 'Paracetamol', '120mg/5ml', 'Syrup', 'Beximco Pharma', 35.00, '60ml bottle'],
        ['Ace', 'Paracetamol', '500mg', 'Tablet', 'Square Pharma', 1.20, 'Per tablet'],
        ['Ace Plus', 'Paracetamol + Caffeine', '500mg+65mg', 'Tablet', 'Square Pharma', 2.50, 'Per tablet'],
        ['Fast', 'Paracetamol', '500mg', 'Tablet', 'Acme Labs', 1.20, 'Per tablet'],
        ['Tofen', 'Ketotifen', '1mg', 'Tablet', 'Beximco Pharma', 3.00, 'Per tablet'],
        ['Clofenac', 'Diclofenac Sodium', '50mg', 'Tablet', 'Square Pharma', 2.00, 'Per tablet'],
        ['Naprox', 'Naproxen', '500mg', 'Tablet', 'Beximco Pharma', 10.00, 'Per tablet'],
        ['Napro-A', 'Naproxen + Esomeprazole', '500mg+20mg', 'Tablet', 'Acme Labs', 12.00, 'Per tablet'],
        ['Etorix', 'Etoricoxib', '90mg', 'Tablet', 'Beximco Pharma', 12.00, 'Per tablet'],

        // Gastric / Ulcer / Acidity
        ['Seclo', 'Omeprazole', '20mg', 'Capsule', 'Square Pharma', 6.00, 'Per capsule'],
        ['Seclo', 'Omeprazole', '40mg', 'Capsule', 'Square Pharma', 9.00, 'Per capsule'],
        ['Sergel', 'Esomeprazole', '20mg', 'Capsule', 'Healthcare Pharma', 7.00, 'Per capsule'],
        ['Sergel', 'Esomeprazole', '40mg', 'Capsule', 'Healthcare Pharma', 10.00, 'Per capsule'],
        ['Maxpro', 'Esomeprazole', '20mg', 'Tablet', 'Renata Limited', 7.00, 'Per tablet'],
        ['Maxpro', 'Esomeprazole', '40mg', 'Tablet', 'Renata Limited', 10.00, 'Per tablet'],
        ['Losectil', 'Omeprazole', '20mg', 'Capsule', 'Eskayef Pharma', 6.00, 'Per capsule'],
        ['Pantonix', 'Pantoprazole', '20mg', 'Tablet', 'Incepta Pharma', 7.00, 'Per tablet'],
        ['Pantonix', 'Pantoprazole', '40mg', 'Tablet', 'Incepta Pharma', 10.00, 'Per tablet'],
        ['Finix', 'Rabeprazole', '20mg', 'Tablet', 'Opsonin Pharma', 7.00, 'Per tablet'],
        ['Omidon', 'Domperidone', '10mg', 'Tablet', 'Incepta Pharma', 3.50, 'Per tablet'],
        ['Motigut', 'Domperidone', '10mg', 'Tablet', 'Square Pharma', 3.50, 'Per tablet'],
        ['Entacyd Plus', 'Aluminium + Magnesium Hydroxide', '200ml', 'Syrup', 'Square Pharma', 110.00, '200ml bottle'],
        ['Gaviscon', 'Sodium Alginate', '200ml', 'Syrup', 'Reckitt', 250.00, '200ml bottle'],

        // Antibiotics
        ['Zimax', 'Azithromycin', '500mg', 'Tablet', 'Square Pharma', 35.00, 'Per tablet'],
        ['Azithrocin', 'Azithromycin', '500mg', 'Tablet', 'Beximco Pharma', 35.00, 'Per tablet'],
        ['Moxacil', 'Amoxicillin', '500mg', 'Capsule', 'Square Pharma', 6.75, 'Per capsule'],
        ['Fimoxyl', 'Amoxicillin', '500mg', 'Capsule', 'Opsonin Pharma', 6.75, 'Per capsule'],
        ['Cef-3', 'Cefixime', '200mg', 'Capsule', 'Square Pharma', 35.00, 'Per capsule'],
        ['Cef-3', 'Cefixime', '400mg', 'Capsule', 'Square Pharma', 50.00, 'Per capsule'],
        ['Orcef', 'Cefixime', '200mg', 'Capsule', 'Healthcare Pharma', 35.00, 'Per capsule'],
        ['Ciprocin', 'Ciprofloxacin', '500mg', 'Tablet', 'Square Pharma', 15.00, 'Per tablet'],
        ['Amodis', 'Metronidazole', '400mg', 'Tablet', 'Square Pharma', 1.70, 'Per tablet'],
        ['Filmet', 'Metronidazole', '400mg', 'Tablet', 'Renata Limited', 1.70, 'Per tablet'],
        ['Fluclox', 'Flucloxacillin', '500mg', 'Capsule', 'Acme Labs', 12.00, 'Per capsule'],
        ['Kilbac', 'Cefuroxime', '500mg', 'Tablet', 'Incepta Pharma', 45.00, 'Per tablet'],

        // Allergy & Respiratory
        ['Alatrol', 'Cetirizine', '10mg', 'Tablet', 'Square Pharma', 3.00, 'Per tablet'],
        ['Fexo', 'Fexofenadine', '120mg', 'Tablet', 'Square Pharma', 9.00, 'Per tablet'],
        ['Fexo', 'Fexofenadine', '180mg', 'Tablet', 'Square Pharma', 12.00, 'Per tablet'],
        ['Fenadin', 'Fexofenadine', '120mg', 'Tablet', 'Renata Limited', 9.00, 'Per tablet'],
        ['Monas', 'Montelukast', '10mg', 'Tablet', 'Acme Labs', 16.00, 'Per tablet'],
        ['Montair', 'Montelukast', '10mg', 'Tablet', 'Incepta Pharma', 16.00, 'Per tablet'],
        ['Deslor', 'Desloratadine', '5mg', 'Tablet', 'Square Pharma', 5.00, 'Per tablet'],
        ['Azmasol', 'Salbutamol', '100mcg', 'Inhaler', 'Beximco Pharma', 250.00, 'Per inhaler'],
        ['Bextram Inhaler', 'Beclomethasone', '250mcg', 'Inhaler', 'Beximco Pharma', 450.00, 'Per inhaler'],

        // Diabetes, Blood Pressure & Heart (Common Lifetime Meds)
        ['Comet', 'Metformin', '500mg', 'Tablet', 'Square Pharma', 4.00, 'Per tablet'],
        ['Comet', 'Metformin', '850mg', 'Tablet', 'Square Pharma', 6.00, 'Per tablet'],
        ['Gluconor', 'Glimepiride', '2mg', 'Tablet', 'Square Pharma', 8.00, 'Per tablet'],
        ['Secrin', 'Glimepiride', '2mg', 'Tablet', 'Incepta Pharma', 8.00, 'Per tablet'],
        ['Jardiance', 'Empagliflozin', '10mg', 'Tablet', 'Boehringer', 55.00, 'Per tablet'],
        ['Linatab', 'Linagliptin', '5mg', 'Tablet', 'Incepta Pharma', 20.00, 'Per tablet'],
        ['Bizoran', 'Amlodipine + Olmesartan', '5mg+20mg', 'Tablet', 'Beximco Pharma', 15.00, 'Per tablet'],
        ['Amdocal', 'Amlodipine', '5mg', 'Tablet', 'Beximco Pharma', 5.00, 'Per tablet'],
        ['Osartil', 'Losartan Potassium', '50mg', 'Tablet', 'Incepta Pharma', 8.00, 'Per tablet'],
        ['Angilock', 'Losartan Potassium', '50mg', 'Tablet', 'Square Pharma', 8.00, 'Per tablet'],
        ['Cardobis', 'Bisoprolol', '2.5mg', 'Tablet', 'Square Pharma', 6.00, 'Per tablet'],
        ['Atova', 'Atorvastatin', '10mg', 'Tablet', 'Beximco Pharma', 12.00, 'Per tablet'],
        ['Atova', 'Atorvastatin', '20mg', 'Tablet', 'Beximco Pharma', 18.00, 'Per tablet'],
        ['Rostin', 'Rosuvastatin', '10mg', 'Tablet', 'Incepta Pharma', 20.00, 'Per tablet'],
        ['Ecosprin', 'Aspirin', '75mg', 'Tablet', 'Acme Labs', 0.90, 'Per tablet'],
        ['Clopid', 'Clopidogrel', '75mg', 'Tablet', 'Drug International', 10.00, 'Per tablet'],
        ['Thyrox', 'Levothyroxine', '50mcg', 'Tablet', 'Renata Limited', 2.50, 'Per tablet'],

        // Vitamins, Supplements & Injections
        ['Bextram Gold', 'Multivitamin + Minerals', 'Standard', 'Tablet', 'Beximco Pharma', 11.00, 'Per tablet'],
        ['D-Rise', 'Cholecalciferol (Vitamin D3)', '40000 IU', 'Capsule', 'Beximco Pharma', 45.00, 'Per capsule'],
        ['D-Rise', 'Cholecalciferol (Vitamin D3)', '2000 IU', 'Capsule', 'Beximco Pharma', 5.00, 'Per capsule'],
        ['Calbo-D', 'Calcium + Vitamin D3', '500mg+200IU', 'Tablet', 'Square Pharma', 10.00, 'Per tablet'],
        ['Neuro-B', 'Vitamin B1 + B6 + B12', '100+200+200mg', 'Tablet', 'Square Pharma', 10.00, 'Per tablet'],
        ['Ceevit', 'Vitamin C', '250mg', 'Tablet', 'Square Pharma', 1.90, 'Per tablet'],
        ['Ceevit Forte', 'Vitamin C', '500mg', 'Tablet', 'Square Pharma', 4.50, 'Per tablet'],
        ['Zinc B', 'Zinc + B-Complex', '100ml', 'Syrup', 'Square Pharma', 75.00, '100ml bottle'],
        ['Folison', 'Folic Acid', '5mg', 'Tablet', 'Jayson Pharma', 0.50, 'Per tablet'],
        ['I-V-Cobal', 'Mecobalamin (Vitamin B12)', '500mcg', 'Injection', 'Incepta Pharma', 85.00, 'Per ampoule'],
        ['Lantus SoloStar', 'Insulin Glargine', '100 IU/ml', 'Injection', 'Sanofi', 1150.00, 'Per pen'],
        ['Humalog Mix', 'Insulin Lispro', '100 IU/ml', 'Injection', 'Eli Lilly', 980.00, 'Per vial/pen'],
        ['Napa Drops', 'Paracetamol', '80mg/ml', 'Drops', 'Beximco Pharma', 25.00, '15ml bottle'],
        ['Tears Naturale', 'Hypromellose', '15ml', 'Drops', 'Alcon', 220.00, '15ml bottle'],
        ['Neobacrin', 'Neomycin + Bacitracin', '10g', 'Ointment', 'GSK', 45.00, '10g tube'],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO medicine_catalog (brand_name, generic_name, strength, form_type, manufacturer, unit_mrp, pack_info)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    $pdo->beginTransaction();
    try {
        foreach ($rows as $row) {
            $stmt->execute($row);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
    }
}
