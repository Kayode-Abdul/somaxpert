<?php
$content = file_get_contents('/Applications/XAMPP/xamppfiles/htdocs/lims-laravel/app/Models/Patient.php');
$content = str_replace(
    "    protected \$fillable = [",
    "    protected \$appends = ['age'];\n\n    public function getAgeAttribute()\n    {\n        if (!\$this->date_of_birth) return 'N/A';\n        \$now = now();\n        \$dob = \$this->date_of_birth;\n        \$years = \$dob->diffInYears(\$now);\n        \$months = \$dob->diffInMonths(\$now) % 12;\n        \$days = \$dob->diffInDays(\$now->subMonths(\$months)->subYears(\$years));\n        if (\$years > 0) return \$years . ' Yrs';\n        if (\$months > 0) return \$months . ' Mos';\n        if (\$days > 0) return \$days . ' Days';\n        return 'N/A';\n    }\n\n    protected \$fillable = [",
    $content
);
file_put_contents('/Applications/XAMPP/xamppfiles/htdocs/lims-laravel/app/Models/Patient.php', $content);
