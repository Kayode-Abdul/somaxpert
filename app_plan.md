# Desktop App Improvements Plan

## 1. Fix Desktop Login (Database Seeding)
When the desktop app runs for the first time, NativePHP creates a fresh local SQLite database. Although migrations are run, the database is completely empty (no users exist), which is why logging in fails.

**Solution**: Update the desktop initialization script (`main.cjs`) to automatically run database seeders (`php artisan db:seed --force`) if the database file was just created. This will populate the local desktop database with the default admin credentials (e.g., `admin@lims.com`) and default roles so you can log in immediately.

## 2. Redesign Desktop Landing Page
The current `/desktop-welcome` page (Phase 3) still looks like a web landing page (with a navbar, large marketing text, feature chips, and a footer). A desktop application should feel like a native software launcher.

**Solution**: Redesign `DesktopWelcome.tsx` to remove the web-like navbar and footer. Create a sleek, native-feeling splash and login launcher. The new design will feature a clean, centered interface with a frosted-glass (glassmorphism) login/register card and dynamic background, giving it a premium "software" feel rather than a "website" feel.

Please let me know if you approve this approach or if you have specific preferences for the desktop launcher design!
