const fs = require('fs');
const file = '/Applications/XAMPP/xamppfiles/htdocs/lims-laravel/resources/js/Pages/TestOrders/Create.tsx';
let content = fs.readFileSync(file, 'utf8');

// Add calculateDob function inside Create component if it's not there
const calculateDobCode = `
    const calculateDob = (years: number | string, months: number | string, weeks: number | string, days: number | string) => {
        const d = new Date();
        d.setFullYear(d.getFullYear() - Number(years || 0));
        d.setMonth(d.getMonth() - Number(months || 0));
        d.setDate(d.getDate() - (Number(weeks || 0) * 7) - Number(days || 0));
        return d.toISOString().split('T')[0];
    };
`;

if (!content.includes('const calculateDob')) {
    content = content.replace('const [newPatient, setNewPatient] = useState({', calculateDobCode + '\n    const [newPatient, setNewPatient] = useState({\n        date_of_birth: \'\',');
}

// Ensure date_of_birth is in the reset state
content = content.replace(/age_days: '',\n\s*age_group: '',/g, "date_of_birth: '',\n                    age_days: '',\n                    age_group: '',");

// Update handleAgeChange for newPatient
const handleAgeChangeCode = `
    const handleNewPatientAgeChange = (field: 'age' | 'age_months' | 'age_weeks' | 'age_days', value: string) => {
        setNewPatient(prev => {
            const updated = { ...prev, [field]: value };
            updated.date_of_birth = calculateDob(
                updated.age || 0,
                updated.age_months || 0,
                updated.age_weeks || 0,
                updated.age_days || 0
            );
            if (field === 'age' && value) {
                updated.age_group = Number(value) < 18 ? 'Child' : 'Adult';
            }
            return updated;
        });
    };
`;

if (!content.includes('handleNewPatientAgeChange')) {
    content = content.replace('const handleCreatePatient =', handleAgeChangeCode + '\n    const handleCreatePatient =');
}

// Replace the onChange handlers for age inputs
content = content.replace(/onChange=\{\(e\) => setNewPatient\(\{ \.\.\.newPatient, age: e\.target\.value \}\)\}/g, "onChange={(e) => handleNewPatientAgeChange('age', e.target.value)}");
content = content.replace(/onChange=\{\(e\) => setNewPatient\(\{ \.\.\.newPatient, age_months: e\.target\.value \}\)\}/g, "onChange={(e) => handleNewPatientAgeChange('age_months', e.target.value)}");
content = content.replace(/onChange=\{\(e\) => setNewPatient\(\{ \.\.\.newPatient, age_weeks: e\.target\.value \}\)\}/g, "onChange={(e) => handleNewPatientAgeChange('age_weeks', e.target.value)}");
content = content.replace(/onChange=\{\(e\) => setNewPatient\(\{ \.\.\.newPatient, age_days: e\.target\.value \}\)\}/g, "onChange={(e) => handleNewPatientAgeChange('age_days', e.target.value)}");

fs.writeFileSync(file, content);
