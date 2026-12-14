# Realtime Database rules tests

Runs `public/push-configurations/firebase-realtime.rules.json` against the Firebase Database emulator and checks,
for anonymous callers, riders, drivers, fleet owners, staff and food-store users, what each may read and write.

```bash
cd tests/firebase-rules
npm install
npm test          # needs Java 17+ for the emulator
```

Run it after ANY change to the rules. Expected: every check passes (`N/N rule checks passed`).
