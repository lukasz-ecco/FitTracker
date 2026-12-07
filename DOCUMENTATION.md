# Dokumentacja Projektu FitTracker

FitTracker to aplikacja internetowa do śledzenia treningów, pomiarów ciała oraz generowania spersonalizowanych rekomendacji ćwiczeń na podstawie obranych celów treningowych.

## 1. Stos Technologiczny

### Aplikacja Webowa (Backend & Web Frontend)
- **Backend:** PHP 8.4 (FrankenPHP na Alpine Linux), Symfony 7.4, API Platform
- **Baza danych:** Relacyjna baza danych obsługiwana przez Doctrine ORM (PostgreSQL 16)
- **Szablony:** Twig
- **Frontend / CSS:** Tailwind CSS (zintegrowany poprzez `symfonycasts/tailwind-bundle`), Alpine.js do interaktywnych komponentów (np. estetyczne rozwijane listy wyboru).
- **Testy:** PHPUnit

> Uwaga: Projekt webowy nie korzysta z tradycyjnego ekosystemu Node.js / NPM w głównym katalogu. Budowanie stylów Tailwind odbywa się bezpośrednio za pomocą dostarczonego bundle'a z poziomu CLI konsoli Symfony.

### Aplikacja Mobilna (Mobile)
- **Framework:** React Native, Expo, Expo Router (nawigacja oparta na plikach - Stack / Tabs).
- **Stylizacja:** Tailwind (StyleSheet API z zachowaniem nazewnictwa w UI Kit).
- **Komunikacja z API:** Axios (z interceptorami JWT).
- **Zarządzanie stanem:** React Context API (`AuthContext` z automatycznym odświeżaniem tokenów i sesji).

## 2. Struktura Bazy Danych i Encje

Aplikacja opiera się na relacyjnym modelu danych. Poniżej znajduje się opis najważniejszych encji w projekcie:

### Autoryzacja i Użytkownicy
- **User:** Reprezentuje użytkownika systemu. Przechowuje standardowe dane autoryzacyjne (email, zahasłowane hasło, role systemu Symfony) oraz posiada przypisane do siebie pomiary i cele treningowe. Przechowuje również dodatkowe dane fizyczne: płeć (`gender`), wiek (`age`), waga (`weight`), wzrost (`height`).
- **Endpoint Profilu:** Ze względu na unikalne reguły (brak ogólnodostępnej ścieżki PATCH/PUT na `User` w API Platform), autoryzacja oraz odczyt/modyfikacja profilu oparta jest na dedykowanym kontrolerze. Dostęp do własnego profilu (odczyt/edycja) odbywa się za pomocą zunifikowanego i w pełni udokumentowanego (OpenAPI) zasobu `GET/PATCH /api/me`.

### Autentykacja JWT i Mechanizm Refresh Token (Silent Refresh)
W celu zagwarantowania bezpieczeństwa i wygody użytkownika (aby sesja treningowa na siłowni nigdy nie została przerwana przez wygaśnięcie tokena), wdrożono dwuskładnikowy system tokenów:
1. **Access Token (Krótkotrwały JWT):**
   - Czas życia: 1 godzina (`ttl: 3600s`).
   - Generowany przez `LexikJWTAuthenticationBundle`.
   - Przekazywany w nagłówku HTTP `Authorization: Bearer <token>`.
2. **Refresh Token (Długotrwały token odświeżający):**
   - Czas życia: 30 dni (`ttl: 2592000s`).
   - Obsługiwany przez `GesdinetJWTRefreshTokenBundle` z dedykowaną encją `App\Entity\RefreshToken` i tabelą `refresh_tokens`.
   - Zwracany w odpowiedzi po udanym logowaniu (`POST /api/login`).
   - **Endpoint Odświeżania (`POST /api/token/refresh`):**
     - Przyjmuje w ciele JSON: `{ "refresh_token": "..." }`.
     - Zwraca nowy, świeży access token `{ "token": "...", "refresh_token": "..." }`.
     - Dostęp publiczny (`PUBLIC_ACCESS`) w `security.yaml` z dedykowanym firewallem `refresh_jwt` i punktem wejścia `entry_point: jwt`.
3. **Architektura Cichego Odświeżania w Aplikacji Mobilnej (Silent Refresh):**
   - **Magazyn Bezpieczny (`expo-secure-store`):** Przechowuje zarówno `jwt_token`, jak i `jwt_refresh_token` w zaszyfrowanym magazynie urządzenia (`SecureStore`).
   - **Axios Response Interceptor (`mobile/src/api/client.ts`):**
     - Przechwytuje błędy `401 Unauthorized` z API (poza `/login` i `/token/refresh`).
     - **Blokada współbieżności i kolejkowanie (`failedQueue`):** Jeśli kilka równoległych zapytań otrzyma 401 jednocześnie, wysyłane jest tylko jedno zapytanie odświeżające, a pozostałe oczekują w kolejce Promise'ów.
     - Po otrzymaniu nowego tokena, interceptor uaktualnia `SecureStore`, podmienia nagłówek `Authorization` i automatycznie ponawia wszystkie oczekujące żądania.
     - Użytkownik nie doświadcza żadnego wylogowania ani błędu w trakcie realizowania treningu.
   - **Bezpieczne Wylogowanie (`AuthContext`):** Funkcja `logout()` atomowo usuwa oba klucze (`jwt_token`, `jwt_refresh_token`) z pamięci urządzenia.

### Pomiary Ciała
- **BodyParts:** Słownik zawierający dostępne części ciała (np. klatka piersiowa, ramiona, talia, biodra, uda), które użytkownik może mierzyć.
  - *Atrybuty:* `name` (kanoniczna nazwa polska), `sortOrder` (kolejność anatomiczna od góry do dołu ciała: Szyja = 10, Klatka Piersiowa = 20, Ramiona = 40, Przedramiona = 50, Talia = 60, Biodra = 70, Uda = 80, Łydki = 90), `isMeasurable` (flaga boolean określająca, czy partia nadaje się do pomiarów obwodów w cm; wyklucza z pomiarów pozycje czysto atlasowe, np. "Ćwiczenia Cardio", oraz "Plecy", których obwód z definicji jest mierzony w ramach klatki piersiowej).
  - *API & Kolejność:* Domyślne sortowanie w API Platform po `sortOrder ASC`. Aplikacja mobilna automatycznie filtruje pozycje (`isMeasurable: true`) i wyświetla kafelki oraz grupy pomiarów w logicznym porządku anatomicznym sylwetki.
- **Meseurments (Pomiary):** Przechowuje pojedyncze wpisy z wynikami pomiarów dla konkretnego użytkownika. 
  - *Relacje:* Połączone z `User` (kto dokonał pomiaru) oraz `BodyParts` (jakiej części ciała dotyczy).
  - *Walidacja:* Posiada wewnętrzną logikę (Assert) uniemożliwiającą wprowadzenie pomiarów z datą w przyszłości lub starszą niż 7 dni.

### Anatomia i Atlas Ćwiczeń
- **Exercises:** Główny słownik ćwiczeń. Zawiera nazwę, poziom trudności w skali od 1 do 9 oraz ogólny typ ćwiczenia.
- **Muscles:** Słownik określający ludzkie mięśnie.
- **ExerciseMuscle:** Encja łącząca określone ćwiczenie z zaangażowanymi w nie mięśniami (relacja Many-to-Many poprzez tabelę pośrednią). Wykorzystuje PHP Enum `MuscleActivationLevel`, określający stopień zaangażowania danego mięśnia podczas konkretnego ruchu.

### Cele Treningowe
- **GoalType:** Słownik typów celów treningowych przechowywany w bazie danych. Zawiera klucz maszynowy (`name`, np. `weight_loss`) oraz polską etykietę wyświetlaną użytkownikowi (`label`, np. `Redukcja wagi`). Pozwala administratorowi zarządzać dostępnymi celami bez modyfikacji kodu.
- **TrainingGoal:** Reprezentuje aktywny cel treningowy wyznaczony przez użytkownika. Powiązany z `GoalType` (typ celu), poziomem zaawansowania (1-3) oraz ewentualnymi notatkami.
- **ExerciseSupportedGoal:** Powiązanie określające, do których `GoalType` dane ćwiczenie pasuje najlepiej.

### Relacja Trener - Podopieczny
- **TrainerTraineeConnection:** Encja łącząca konta trenera i podopiecznego (relacja Many-to-Many między użytkownikami z wykorzystaniem tabeli pośredniej).
  - *Atrybuty:* Obejmuje status zaproszenia (`PENDING`, `ACCEPTED`, `REJECTED`), datę utworzenia powiązania oraz znacznik `isMain`, określający, czy dany trener jest trenerem głównym podopiecznego.
  - *Role:* Przypisywanie ról odbywa się podczas rejestracji, gdzie użytkownik wybiera, czy zakłada konto jako Trener (`ROLE_TRAINER`), czy Podopieczny (`ROLE_TRAINEE`).

### System Zapisywania Treningów
- **Workout:** Reprezentuje pojedynczą jednostkę treningową (plan lub odbytą sesję). Zawiera nazwę, status (`DRAFT`, `PLANNED`, `COMPLETED`), właściciela (`user`) oraz opcjonalnie trenera (`trainer`), który ten plan ułożył.
  - Posiada opcjonalne powiązanie z planem treningowym (`trainingPlan`), kolejność w cyklu (`dayNumber`) oraz flagę dnia odpoczynku (`isRestDay`).
  - **Treningi poza planem:** Pole `trainingPlan` jest opcjonalne (`nullable: true`) – użytkownik może w każdej chwili stworzyć niezależny trening wolny, który nie należy do żadnego cyklu.
- **WorkoutExercise:** Reprezentuje określone ćwiczenie przypisane do konkretnego treningu (łączy `Workout` z `Exercises`). Przechowuje unikalne notatki (np. wskazówki dotyczące techniki) oraz kolejność wykonywania w planie.
- **WorkoutExerciseSet:** Reprezentuje pojedynczą serię w danym ćwiczeniu. 
  - *Atrybuty:* Numer serii, ilość powtórzeń, założony ciężar oraz tempo (np. "3-1-X-1").
  - *Mechanika Drop Set:* Możliwość określenia serii jako "Drop Set" (`isDropSet`) wraz ze wskazaniem serii nadrzędnej (`parentSet`), co pozwala na kaskadowe przypisywanie redukcji ciężaru.

### Szablony Treningowe (Workout Templates - Wzorzec Blueprint vs Execution Log)
W celu odseparowania schematów wielokrotnego użytku od historii odbytych treningów wprowadzono dedykowany model szablonów:
- **WorkoutTemplate:** Reprezentuje ponadczasowy szablon treningu (np. "Push A - Klatka i Triceps"). Zawiera nazwę, opcjonalny opis, właściciela (`user`), powiązanego trenera (`trainer`), datę utworzenia oraz listę przypisanych ćwiczeń (`exercises`).
- **WorkoutTemplateExercise:** Ćwiczenie przypisane do szablonu z określoną kolejnością (`orderIndex`) oraz wskazówkami technicznymi (`notes`).
- **WorkoutTemplateExerciseSet:** Założenia serii w szablonie (numer serii, sugerowana liczba powtórzeń, sugerowany ciężar, tempo).
- **Zasady Biznesowe Szablonów:**
  - **Bezpieczeństwo historii:** Przekształcenie odbytego treningu w szablon (`POST /api/workout-templates/from-workout/{id}`) kopiuje ćwiczenia i serie do nowego obiektu `WorkoutTemplate`. Oryginalny trening w historii (`Workout`) pozostaje w 100% nienaruszony.
  - **Brak mieszania na listach:** Historia i bieżące treningi (`/api/workouts`) zawierają wyłącznie jednostki `Workout`. Szablony pobierane są osobnym endpointem (`/api/workout-templates`) i nie pojawiają się w historii ani kalendarzu sesji.
  - **Klonowanie do Planu:** Dodanie szablonu jako dnia w planie treningowym (`POST /api/training-plans/{id}/workouts` z `templateId`) powoduje głębokie sklonowanie ćwiczeń i serii do nowo utworzonego obiektu `Workout` przypisanego do cyklu. Dzięki temu modyfikacja ćwiczeń podczas treningu lub w danym cyklu nie wpływa na nadrzędny szablon.
- **API Szablonów Treningowych (`/api/workout-templates`):**
  - `GET /api/workout-templates` – pobranie listy szablonów zalogowanego użytkownika,
  - `GET /api/workout-templates/{id}` – pobranie pełnych szczegółów szablonu wraz z ćwiczeniami i seriami,
  - `POST /api/workout-templates` – utworzenie nowego szablonu od zera,
  - `POST /api/workout-templates/from-workout/{workoutId}` – utworzenie szablonu na podstawie historycznego treningu,
  - `PATCH /api/workout-templates/{id}` – aktualizacja nazwy lub opisu szablonu,
  - `DELETE /api/workout-templates/{id}` – usunięcie szablonu.

### System Cykli i Planów Treningowych (Training Plan & Cycle)
- **TrainingPlan:** Reprezentuje całościowy cykl treningowy (np. "FBW 3 dni", "Push-Pull-Legs 6 dni"). Zawiera:
  - `name`: Nazwa planu/cyklu,
  - `description`: Opis i założenia cyklu,
  - `user`: Użytkownik / podopieczny, dla którego plan jest przeznaczony,
  - `creator`: Twórca planu (sam użytkownik lub trener tworzący plan dla podopiecznego),
  - `isActive`: Flaga określająca, czy cykl jest aktualnie realizowany przez użytkownika (aktywacja jednego planu automatycznie dezaktywuje pozostałe plany tego użytkownika),
  - `cycleDays`: Długość cyklu treningowego w dniach (domyślnie 7, w pełni konfigurowalna przez użytkownika: np. 3, 4, 5, 7, 14 dni).
- **Struktura dni cyklu (z użyciem dedykowanej encji TrainingPlanDay - Wzorzec Blueprint vs Execution Log):**
  - W celu eliminacji antywzorca mieszania założeń planu z historią treningów wprowadzono dedykowany model dni planu:
    - **`TrainingPlanDay`:** Reprezentuje pozycję/dzień w cyklu (`dayNumber`), powiązany relacją `OneToMany` z `TrainingPlan` (`days`).
    - **`TrainingPlanDayExercise` & `TrainingPlanDayExerciseSet`:** Dedykowane encje ćwiczeń i serii przypisanych do dnia planu.
    - **Czysta historia w `Workout`:** Tabela `workout` zawiera wyłącznie rzeczywiste sesje treningowe użytkownika (`COMPLETED`, `IN_PROGRESS`, `DRAFT`). Sesje wykonane w ramach cyklu posiadają referencję `trainingPlan` oraz opcjonalnie `planDay`, ale **nie zaśmiecają już kolekcji dni planu** ani ogólnej listy historii sesji szablonami ze statusem `PLANNED`.
  - **Wiele aktywności w jednym dniu:** System umożliwia zaplanowanie kilku treningów lub kilku aktywności w ramach tego samego dnia cyklu (`dayNumber`), np. rano trening siłowy, a po południu spacer lub rower.
  - **Obowiązek zdefiniowania wszystkich dni cyklu:** Użytkownik ustalając cykl o długości $N$ dni musi określić każdy dzień od 1 do $N$. Dzień może zawierać trening siłowy, lekką aktywność regeneracyjną lub zostać oznaczony jako pełny dzień odpoczynku (Full Rest Day).
  - **Typy jednostek w cyklu:**
    - **Trening siłowy (`activityType = 'WORKOUT'`, `isRestDay = false`):** Zawiera ćwiczenia (`TrainingPlanDayExercise`), serie (`TrainingPlanDayExerciseSet`), powiązanie z szablonem (`WorkoutTemplate`) i może być uruchomiony w wizardzie aktywnego treningu.
    - **Lekka aktywność regeneracyjna (`isRestDay = true`, `activityType` np. `'WALK'`, `'CYCLING'`, `'RUNNING'`, `'SWIMMING'`, `'YOGA'`, `'STRETCHING'`, `'OTHER'`):** Zaplanowana aktywność o niskiej intensywności wspierająca regenerację (z opcjonalnym planowanym czasem trwania `plannedDurationMinutes` oraz dystansem `plannedDistanceKm`).
    - **Pełny dzień odpoczynku (`activityType = 'FULL_REST'`, `isRestDay = true`):** Całkowita regeneracja bez jednostki sportowej.
- **Kalkulacja i Podpowiedzi Przerw Pomiędzy Treningami:**
  - System analizuje rozkład jednostek treningowych w cyklu (uwzględniając powrót cykliczny z dnia $N$ do dnia 1) i dostarcza użytkownikowi podpowiedzi dotyczące zaplanowanych przerw regeneracyjnych. Użytkownik ma pełną swobodę decyzyjną (brak sztywnej blokady), a system edukuje i wskazuje liczbę dni odpoczynku pomiędzy sesjami siłowymi.
- **API Cykli Treningowych (`/api/training-plans`):**
  - `GET /api/training-plans` – pobieranie listy planów (dla trenera możliwość filtrowania po `?traineeId=`),
  - `GET /api/training-plans/active` – pobieranie aktualnie aktywnego cyklu użytkownika z pełną rozpiską dni i ćwiczeń,
  - `GET /api/training-plans/active/recommended-workout` – inteligentna rekomendacja jednostki treningowej z aktywnego planu (z priorytetem zaległego treningu, dzisiejszego lub kolejnego w cyklu),
  - `GET /api/training-plans/{id}` – pobranie szczegółów wybranego cyklu,
  - `GET /api/training-plans/{id}/cycle-analysis` – analiza rozkładu cyklu, kalkulacja przerw pomiędzy treningami oraz podpowiedzi regeneracyjne,
  - `POST /api/training-plans` – tworzenie nowego cyklu (z obsługą `cycleDays` oraz walidacją pokrycia wszystkich dni cyklu),
  - `PATCH /api/training-plans/{id}` – edycja nazwy, opisu, długości cyklu (`cycleDays`) i statusu,
  - `POST /api/training-plans/{id}/activate` – aktywacja cyklu,
  - `POST /api/training-plans/{id}/days` – dodanie pozycji (treningu, lekkiej aktywności lub rest day) do cyklu jako `TrainingPlanDay`,
  - `POST /api/training-plans/days/{dayId}/start` – atomowe uruchomienie treningu z planu (tworzy nową sesję `Workout` ze statusem `IN_PROGRESS` z referencją `planDay`, klonując ćwiczenia i serie bez modyfikacji definicji planu),
  - `PATCH /api/training-plans/days/{dayId}` – edycja pozycji w cyklu (w tym `activityType`, `plannedDurationMinutes`, `plannedDistanceKm`),
  - `DELETE /api/training-plans/days/{dayId}` – usunięcie pozycji z cyklu,
  - `DELETE /api/training-plans/{id}` – usunięcie planu (powiązane treningi historyczne zachowują historię, a ich powiązanie z planem jest zerowane).
- **Rekomendacja i Rozpoczynanie Treningu z Planu:**
  - Przy rozpoczęciu nowego treningu (ekran `/workouts/new.tsx`) system prezentuje na samej górze dedykowaną kartę z rekomendowaną jednostką z aktywnego planu:
    1. **Zaległy trening (1. priorytet):** Jeśli użytkownik pominął zaplanowany trening w bieżącym tygodniu/okresie, system jako pierwszą opcję proponuje opuszczoną jednostkę z oznaczeniem `⚠️ Zaległy trening (Dzień X)`.
    2. **Dzisiejszy trening (2. priorytet):** Jeśli brak zaległości i na dziś przypada dzień treningowy, sugerowana jest dzisiejsza sesja `⚡ Dzisiejszy trening (Dzień X)`.
    3. **Kolejny w cyklu (3. priorytet):** Jeśli dzisiaj wypada dzień regeneracji (Rest Day) lub brak treningu na dziś, system sprawdza historię i proponuje kolejną sesję w kolejności `📅 Kolejny trening w Twoim cyklu (Dzień X)`.
  - **Bezpieczeństwo Blueprintu Planu:** Kliknięcie *„Rozpocznij ten trening”* wywołuje `POST /api/training-plans/workouts/{id}/start`, tworząc niezależną jednostkę sesji `Workout` ze statusem `IN_PROGRESS`, dzięki czemu definicja w `TrainingPlanDay` pozostaje nietknięta i może być realizowana w nieskończoność w kolejnych cyklach, nie pojawiając się jako duplikat na liście założeń planu.
  - **Elastyczność:** Użytkownik ma do dyspozycji modal *„Inny dzień z planu”* pozwalający uruchomić dowolny dzień cyklu, opcję *„Wczytaj do edycji”* ładującą ćwiczenia do draftu, jak i możliwość stworzenia klasycznego treningu spontanicznego poniżej.
- **Architektura Modularna Serwisów Planu (`src/Service/TrainingPlan/`):**
  - Wyeliminowano antywzorzec „God Object” z `TrainingPlanService`, dzieląc odpowiedzialności zgodnie z zasadą Single Responsibility Principle (SRP):
    1. **`TrainingPlanService` (Fasada i CRUD):** Zarządza cyklem życia planów (tworzenie, edycja, aktywacja, dodawanie i usuwanie pozycji dni). Pozostałe zadania deleguje do wyspecjalizowanych podserwisów z zachowaniem pełnej wstecznej kompatybilności API.
    2. **`TrainingPlanCycleAnalyzer` (`src/Service/TrainingPlan/`):** Czysty serwis analityczno-kalkulacyjny badający rozkład jednostek treningowych i przerw regeneracyjnych w cyklu (uwzględniając powrót cykliczny $N \rightarrow 1$).
    3. **`TrainingPlanRecommendationService` (`src/Service/TrainingPlan/`):** Dedykowany silnik wyznaczania optymalnego treningu z aktywnego planu w oparciu o priorytety: zaległy trening (`OVERDUE`), dzisiejszy trening (`TODAY`), kolejny w cyklu (`NEXT_IN_CYCLE`).
    4. **`TrainingPlanSessionLauncher` (`src/Service/TrainingPlan/`):** Realizuje wzorzec *Blueprint vs Execution* – odpowiada za atomowy start sesji `Workout` ze statusem `IN_PROGRESS`, głębokie klonowanie ćwiczeń i serii oraz ich inicjalizację (`isCompleted = false`).
  - **Dedykowane testy jednostkowe:** Każdy z wyspecjalizowanych serwisów posiada niezależny zestaw testów jednostkowych (`TrainingPlanCycleTest`, `TrainingPlanRecommendationTest`, `TrainingPlanSessionLauncherTest`, `TrainingPlanServiceTest`), minimalizując złożoność mockowania i gwarantując stabilność logiki biznesowej.

### Interaktywny Dashboard Główny (`mobile/src/app/(app)/index.tsx`)
Ekran startowy aplikacji mobilnej agreguje najważniejsze aspekty bieżącego dnia użytkownika w nowoczesnym, modularnym układzie o podwyższonej estetyce fitness:
- **Pasek nagłówka z datownikiem:** Wyświetla pełną polską datę w formacie uppercase (np. *ŚRODA, 16 WRZEŚNIA*) z akcentem `#10B981`, powitaniem oraz awatarem ze zdjęciem profilowym użytkownika (z fallbackiem do inicjałów).
1. **Aktywności z Planu na Dziś (`TodayPlanCard`):**
   - Nowoczesna karta ze statusem jednostki, liczbą ćwiczeń, responsywnym wskaźnikiem dnia cyklu i bezpośrednim CTA *„Rozpocznij trening”*.
   - Wyróżnia zaległości (`OVERDUE`) z najwyższym priorytetem oraz relaksujący stan regeneracji dla dni odpoczynku.
2. **Co Zrobiono Dzisiaj (`TodayCompletedCard`):**
   - Przestronne, zoptymalizowane kafelki sumaryczne dla czasu sesji (`min`) oraz tonażu (`kg`) o zwięzłych etykietach (`CZAS SESJI`, `TONAŻ`) pozbawionych obcięć i kropek (`...`), z powiększonym paddingiem i czytelnym podziałem metryk.
   - Lista zrealizowanych jednostek z zielonymi odznakami potwierdzenia i skrótami do ich podglądu.
3. **Automatyczny Licznik Kroków z Telefonu (`StepsTrackerCard` & `PhoneStepsModal`):**
   - Zaokrąglony pasek postępu ze wskaźnikiem procentowym oraz pulsującym wskaźnikiem synchronizacji na żywo.
   - Nowoczesne kafelki metryk dla spalonych kalorii (`kcal`) z ikoną płomienia oraz przebytego dystansu (`km`) z ikoną trasy.
4. **Waga i Parametry Ciała z Wykresem Trendu (`WeightTrackerCard`, `WeightChart`, `AddWeightModal`):**
   - Wyróżniony kafelek aktualnej wagi, wzrostu oraz BMI z plakietkami kategorii.
   - Szybka akcja *„Zapisz”* otwierająca nowoczesny modal ze stepperem cyfrowym.
   - Wykres liniowy (`WeightChart`) zmian wagi w czasie z trendem, wektorowymi liniami łączącymi i efektem *halo glow* na ostatnim punkcie.
   - **Nowoczesny Formularz Wagi (`AddWeightModal`):** Dedykowany modal o podwyższonej estetyce z centralnym cyfrowym stepperem wagi (`38px`, przyciski `[-]` / `[+]` oraz szybkie chipy delty `-1.0`, `-0.1`, `+0.1`, `+1.0`), estetycznym wyborem dnia (pigułki z kalendarzem) oraz elegancką sekcją notatek.
   - **Wykrywanie i edycja pomiarów z tego samego dnia:** Formularz `AddWeightModal` sprawdza, czy dla wybranej daty (lokalny format YYYY-MM-DD) istnieje już zarejestrowana waga (weryfikacja lokalna + bezpośredni fallback do `GET /api/weight-logs/check?date=...`). Jeśli pomiar istnieje, aplikacja:
     - Wyświetla w modalu elegancki bursztynowy baner z odznaką dotychczasowej wagi i informacją o trybie korekty,
     - Wstępnie uzupełnia pole wagi wartością z tego dnia i zmienia przycisk na „Zaktualizuj pomiar”,
     - Po zatwierdzeniu wysyła aktualizację (PUT lub POST z `allowUpdate: true`).
5. **Endpointy Backendowe Dashboardu i Wagi (`DashboardApiController`):**
   - `GET /api/dashboard/summary` – agreguje plan na dziś, ukończone sesje, kroki i metryki wagi w jednym zoptymalizowanym zapytaniu.
   - `GET /api/weight-logs` – pobiera pełną historię wpisów wagi użytkownika.
   - `GET /api/weight-logs/check?date=YYYY-MM-DD` – sprawdza, czy użytkownik zarejestrował już wagę w danym dniu.
   - `POST /api/weight-logs` – dodaje pomiar wagi (lub bezpiecznie aktualizuje wpis z tego samego dnia), aktualizuje profil `User` i zwraca rekord.
   - `PUT /api/weight-logs/{id}` – bezpośrednia aktualizacja wskazanego pomiaru wagi.
6. **Nowoczesny Formularz Edycji Profilu (`/profile/edit.tsx`):**
   - **Modularna architektura React Native:** Zgodnie z zasadami SRP, ekran w `app/` stanowi lekki widok szkieletowy (< 150 linii), logika stanu i synchronizacji z API znajduje się w dedykowanym custom hooku `useEditProfile` (`src/hooks/useEditProfile.ts`), typy w `src/types/profile.ts`, a komponenty UI w `src/components/profile/`.
   - **Interaktywny Awatar (`ProfileAvatarPicker`):** Prezentuje aktualne zdjęcie z backendu lub wybrane lokalnie z biblioteki zdjęć (`ImagePicker`), z miękką poświatą, inicjałami w przypadku braku zdjęcia oraz dedykowanym przyciskiem aparatu.
   - **Nowoczesne Pola Formularza (`ProfileInputField`):** Stylizowane pola tekstowe z ikonami, dynamicznym podświetleniem obramowania i tła w stanie skupienia (focus) oraz etykietami jednostek (`lat`, `cm`, `kg`).
   - **Selektor Płci (`ProfileGenderSelector`):** Interaktywne kafelki wyboru płci z dedykowanymi ikonami i kolorystyką (Mężczyzna / Kobieta).
   - **Kalkulacja i Podgląd BMI Na Żywo (`ProfileBmiPreview`):** Przy wprowadzaniu wzrostu i wagi system w czasie rzeczywistym oblicza wskaźnik BMI i prezentuje go wraz z kolorową plakietką kategorii (Niedowaga, Waga prawidłowa, Nadwaga, Otyłość) i wskazówką zdrowotną.
   - **Backend (`UserProfileService`, `PATCH /api/me`):** Zapewnia bezpieczną aktualizację imienia (`name`), nazwiska (`surrname`), wieku, płci, wzrostu, wagi oraz zdjęcia profilowego (base64) z natychmiastową synchronizacją stanu w `AuthContext`.

### Przebieg Treningu (Interaktywny interfejs)
Sekcja `/training-plan` umożliwia przegląd i realizację treningów.
- **Lista Treningów (`index`):** Wyświetla kafelki ze wszystkimi treningami użytkownika (`DRAFT`, `PLANNED`, `COMPLETED`).
- **Przegląd i Aktualizacja Na Bieżąco (`show`):** Po wejściu w trening otwiera się widok jego realizacji. Użytkownik widzi kolejne ćwiczenia i serie.
  - Wykorzystanie **Stimulus.js** (`workout_controller.js`) umożliwia modyfikowanie powtórzeń, ciężaru i statusu odhaczenia (`isCompleted`) "w locie" (Ajax/Fetch API). Zmiany zapisywane są bezpośrednio w bazie bez konieczności przeładowywania strony. Wprowadzono wskaźniki stanu i potwierdzenia zapisu (zielony ptaszek).

- **Tworzenie treningu (Szybkie dodawanie i autouzupełnianie):** Ekran `/workouts/new.tsx` pozwala na natychmiastowe tworzenie treningu spontanicznego z poziomu jednego formularza.
  - **Wyszukiwarka z Autocompletem (`ExerciseAutocomplete`):** Wyszukiwanie ćwiczeń w czasie rzeczywistym bezpośrednio pod polami nazwy i notatek, bez konieczności przechodzenia do osobnego ekranu.
  - **Automatyczne pobieranie parametrów z historii (`GET /api/exercises/{id}/last-history`):** Po kliknięciu ćwiczenia w liście podpowiedzi, system sprawdza ostatni ukończony trening (`COMPLETED`) użytkownika z tym ćwiczeniem i natychmiastowo przypisuje tę samą liczbę serii, powtórzeń oraz ciężarów.
  - **Domyślne parametry dla pierwszego razu:** Jeśli użytkownik nigdy wcześniej nie robił danego ćwiczenia, system przydziela 3 serie po 8 powtórzeń z pustym polem ciężaru (z placeholderem `"0"` dla ćwiczeń bez obciążenia).
  - **Atomowy Zapis i Natychmiastowy Start (`/workouts/active`):** Kliknięcie „Rozpocznij Trening” atomowo tworzy trening wraz z ćwiczeniami w API (`POST /api/workouts`) i natychmiastowo uruchamia tryb aktywnego śledzenia sesji (`/workouts/active`), całkowicie omijając pośredni ekran podglądu.
  - **Zapisz jako szablon (`POST /api/workout-templates`):** Dodano możliwość natychmiastowego zapisania skonfigurowanego zestawu ćwiczeń jako wielokrotny szablon bezpośrednio z poziomu formularza tworzenia treningu (przycisk na dole oraz ikona zakładki w nagłówku).
  - **Import ćwiczeń z szablonu (`WorkoutTemplatePickerModal`):** Na ekranie tworzenia treningu dodano dedykowaną akcję „Importuj z szablonu” (dostępną w nagłówku sekcji ćwiczeń oraz w górnym pasku nawigacji). Otwiera ona modal prezentujący wszystkie zapisane szablony użytkownika z wyszukiwarką i podglądem liczby ćwiczeń. Po wybraniu szablonu system automatycznie ładuje pełny zestaw ćwiczeń wraz z seriami do draftu (z inteligentnym zapytaniem o zastąpienie lub dołączenie do obecnych ćwiczeń) oraz ustawia domyślnie nazwę i opis treningu.
- **Historia Treningów (`/workouts/index.tsx`):**
  - Zakładka prezentuje **wyłącznie historyczne, ukończone sesje treningowe** (`status === 'COMPLETED'`), eliminując z widoku niedokończone szkice (`DRAFT`) i przyszłe dni z planu (`PLANNED`).
  - **Pasek statystyk sumarycznych:** Podsumowanie łącznej liczby ukończonych treningów, łącznego czasu spędzonego na sesjach (`h`) oraz sumarycznego podniesionego tonażu (`kg`).
  - **Wyszukiwanie i Filtrowanie:** Wbudowana wyszukiwarka (po nazwie treningu, planu lub ćwiczeniu) oraz szybkie filtry chipów (*Wszystkie*, *Z planu*, *Spontaniczne*).
  - **Karta Historycznego Treningu (`HistoryWorkoutCard`):** Pełny, bogaty podgląd zrealizowanej jednostki:
    - Data i dokładna godzina zakończenia sesji.
    - Oznaczenie źródła: etykieta planu (np. `Plan: FBW • Dzień 2`) lub `Trening spontaniczny`.
    - Kluczowe metryki: czas trwania (`min`), łączna objętość (`kg`), liczba ćwiczeń i wykonanych serii.
    - Pełna lista ćwiczeń i serii: rozbicie na serie z ciężarem i powtórzeniami (`S1: 10 × 60 kg`), oznaczenia `Drop Set`, maksymalny podniesiony ciężar w ćwiczeniu (`Max: X kg`) oraz notatki do ćwiczeń.
    - Rozwijanie i zwijanie długich list ćwiczeń.
    - Szybka akcja *„Zapisz jako szablon”* oraz przejście do pełnego podglądu.
- **Live Workout Tracking (Śledzenie Na Żywo):** Przycisk **"Rozpocznij trening"** (lub **"Wróć do Treningu"** dla treningów w toku) na ekranie szczegółów `/workouts/[id].tsx` uruchamia bezpośrednio tryb Wizard (prowadzenie "za rączkę") bez konieczności przechodzenia przez etap planowania. Ekran `/workouts/active.tsx` wyświetla globalny stoper trwania treningu oraz aktualnie wykonywane ćwiczenie, włączając opis oraz instrukcję GIF. Serie są odhaczane (isCompleted), a po odhaczeniu pojawia się "Rest Timer". Po wejściu w tryb aktywny status treningu automatycznie zmienia się na `IN_PROGRESS`.
- **Opcje Zakończenia Treningu i Tryb Tylko do Podglądu:**
  - W trybie Wizard (`/workouts/active.tsx`): Przycisk *"Zakończ"* (w nagłówku lub po ostatnim ćwiczeniu) wywołuje okno dialogowe z potwierdzeniem, automatycznie oblicza sumaryczną objętość (ciężar × powtórzenia ukończonych serii) oraz czas trwania w minutach, wysyła status `COMPLETED` do API i przekierowuje użytkownika do listy treningów.
  - W widoku szczegółów (`/workouts/[id].tsx`): Dla treningu w toku (`IN_PROGRESS`) dostępny jest przycisk *"Zakończ trening"*. Po zakończeniu widok prezentuje estetyczny baner sukcesu *"Trening Zakończony (Tylko do podglądu)"* z podsumowaniem czasu i objętości.
  - **Tryb Tylko do Podglądu (Read-only dla `COMPLETED`):**
    Gdy trening ma status `COMPLETED`, ekran szczegółów przechodzi w bezwzględny tryb podglądu:
    - Ukryte są wszelkie akcje modyfikujące: przycisk "Dodaj serię", "Edytuj ćwiczenia", "Wznów trening", "Rozpocznij trening" oraz "Zakończ trening".
    - Wiersze serii (`SetRow`) nie renderują edytowalnych pól `TextInput` (brak wywoływania zapytań `PATCH`), lecz statyczne, czytelne pigułki z ciężarem, liczbą powtórzeń oraz statusem ukończenia serii.
    - Bezpośrednie wejście pod adres `/workouts/active?id=...` z zakończonym treningiem zostaje zablokowane komunikatem ostrzegawczym i przekierowaniem do podglądu treningu.
- **Zarządzanie Szablonami i Tworzenie Planów (Mobile):**
  - **Zapis z historii (`/workouts/[id]`):** Na ekranie szczegółów treningu dostępny jest przycisk *"Zapisz jako szablon"*, który jednym kliknięciem tworzy z odbytej sesji wielokrotny szablon.
  - **Dedykowany Kreator Szablonu (`/workouts/templates/new`):**
    - Pełny konfigurator ćwiczeń i serii: możliwość dodawania ćwiczeń z bazy (`ExercisePickerModal`), określania liczby serii, założeń ciężaru, powtórzeń oraz notatek technicznych (`TemplateExerciseItem`).
    - Opcja automatycznego wypełnienia ćwiczeniami i seriami z wybranego historycznego treningu (`WorkoutHistoryPickerModal`).
  - **Zarządzanie i Edycja Szablonów (`/workouts/templates/[id]`):**
    - Pełny ekran edycji istniejącego szablonu: pobiera aktualne ćwiczenia i serie, pozwala na dodawanie nowych ćwiczeń (`ExercisePickerModal`), modyfikację ciężarów, liczby powtórzeń, tempa oraz dodawanie/usuwanie serii (`TemplateExerciseItem`).
    - Zmiany zapisywane są przez `PATCH /api/workout-templates/{id}` (obsługa aktualizacji ćwiczeń i serii w `WorkoutTemplateService`).
    - W przypadku edycji szablonu wywołanej z poziomu dnia w planie (`workoutId`, `planId`), dzień w planie automatycznie synchronizuje swój zestaw ćwiczeń z nową wersją szablonu, a zatwierdzenie zmian przyciskiem *„Zakończ zmiany i wróć do planu”* natychmiast przenosi użytkownika z powrotem do podglądu planu bez zbędnych okien dialogowych.
  - **Tworzenie i Edycja Dni Planu (`AddDayModal`, `EditDayModal`):**
    - W widokach planów kafelki dni (`PlanDayCard`) prezentują przycisk **„Edytuj dzień”** (zamiast „Otwórz trening”), dostępny zarówno dla dni treningowych, jak i dni regeneracji (Rest Day).
    - Lista podglądu ćwiczeń w `PlanDayCard` domyślnie pokazuje do 3 pozycji, a kliknięcie w `+ X więcej ćwiczeń...` płynnie rozwija pełną listę wszystkich ćwiczeń z możliwością ponownego zwinięcia (`Zwiń ćwiczenia`).
    - Komponent `EditDayModal` jest w pełni zorientowany na zarządzanie **szablonem** dnia cyklu:
      - Prezentuje przypisany szablon oraz przycisk **„Edytuj ten szablon (ćwiczenia i serie)”**, który przenosi bezpośrednio do konfiguratora szablonu `/workouts/templates/[id]`.
      - Umożliwia zmianę szablonu na inny z bazy użytkownika (lub utworzenie nowego szablonu na bazie bieżących ćwiczeń).
      - Pozwala na zmianę nazwy i opisu dnia oraz usunięcie dnia z cyklu.
    - Zmiany w dniu planu obsługiwane są przez dedykowany endpoint `PATCH /api/training-plans/workouts/{workoutId}` w `TrainingPlanApiController`.
- **Wspólny Design System UI (`mobile/src/components/ui/`):**
  - **`CustomButton` (`components/ui/CustomButton.tsx`):** Główny, elastyczny komponent przycisku w aplikacji:
    - Rozmiary (`size`): `'sm'` (kompaktowy do kart, akcji i wierszy), `'md'` (standardowy), `'lg'` (duży blokowy formularzy).
    - Warianty (`variant`): `'primary'` (akcent główny brandu), `'secondary'` (ciemny neutralny), `'outline'` (ramka brandowa), `'danger'` (akcje destrukcyjne/usuwanie), `'ghost'` (tekst z ikoną bez tła), `'glass'` (półprzezroczyste tło do kafelków).
    - Wsparcie dla `isLoading`, `disabled`, `icon`, `iconPosition` oraz automatycznego lub wymuszonego `fullWidth`.
  - **`Badge` (`components/ui/Badge.tsx`):** Uniwersalny komponent odznaki / etykiety statusowej:
    - Warianty (`variant`): `'success'` (zielony: ukończony, aktywny, rest day), `'info'` (niebieski: w toku, szablon, liczba ćwiczeń), `'warning'` (bursztynowy: rekord max kg), `'danger'` (czerwony: drop-set, ostrzeżenie), `'purple'` (fioletowy: trening spontaniczny), `'neutral'` (szary: nowy, domyślny).
    - Rozmiary (`size`): `'sm'`, `'md'` z opcjonalną ikoną.
  - Wyeliminowano powielane, pisane ad-hoc inline style przycisków i plakietek w `HistoryWorkoutCard`, `PlanDayCard`, `WorkoutListCard` oraz `EditDayModal`.

### Profile użytkowników
- Każdy użytkownik ma dedykowany profil, na którym widnieje awatar, typ konta (Trener/Podopieczny), cel treningowy oraz statystyki.ownicy mogą zdefiniować swoje priorytety, przechodząc pod adres (trasę) `/training-goal/set`.
- **Wielokrotność Celów:** Użytkownik nie jest ograniczony do jednego celu. System pozwala posiadać i modyfikować wiele aktywnych celów treningowych jednocześnie (np. jednoczesna budowa masy oraz poprawa siły).
- **Poziom Zaawansowania:** Przy konfiguracji celu, użytkownik dobiera swój realny stopień zaawansowania (1 - Początkujący, 2 - Średniozaawansowany, 3 - Zaawansowany).

## 3. Główne Funkcjonalności i Reguły Biznesowe

### Zarządzanie Celami Treningowymi
Użytkownicy mogą zdefiniować swoje priorytety, przechodząc pod adres (trasę) `/training-goal/set`.
- **Wielokrotność Celów:** Użytkownik nie jest ograniczony do jednego celu. System pozwala posiadać i modyfikować wiele aktywnych celów treningowych jednocześnie (np. jednoczesna budowa masy oraz poprawa siły).
- **Poziom Zaawansowania:** Przy konfiguracji celu, użytkownik dobiera swój realny stopień zaawansowania (1 - Początkujący, 2 - Średniozaawansowany, 3 - Zaawansowany).

### System Rekomendacji Ćwiczeń
Spersonalizowana logika dobierająca ćwiczenia jest scentralizowana w serwisie `ExerciseSuggestionService`:
1. W pierwszej kolejności system pobiera z bazy danych **wszystkie aktywne cele** wybranego użytkownika.
2. Następnie, na podstawie każdego z celów wyszukiwane są powiązane ćwiczenia, które aktywnie go wspierają (tabela `ExerciseSupportedGoal`).
3. **Filtrowanie zaawansowania:** Ćwiczenia są rygorystycznie ograniczane maksymalnym poziomem trudności. Trudność jest wyliczana jako mnożnik ustalonego poziomu zaawansowania (Poziom 1 → max trudność 3, Poziom 2 → max 6, Poziom 3 → max 9).
4. System automatycznie agreguje wyniki ze wszystkich list, eliminuje powtarzające się wartości i sortuje wyniki alfabetycznie, aby zaprezentować gotowy zestaw ćwiczeń na stronie `/training-goal/suggestions`.

### Współpraca Trener - Podopieczny
Zaimplementowano moduł łączący trenerów personalnych z podopiecznymi:
- **Dla Trenera (`TrainerController` oraz `TrainerInvitationService`):** Możliwość przeglądania podopiecznych oraz zapraszania nowych poprzez adres e-mail w systemie. Zaproszenia na starcie mają status oczekujący. Logika biznesowa wysyłki i walidacji zaproszeń została odseparowana do dedykowanego serwisu.
- **Dla Podopiecznego (`TraineeController`):** Możliwość przeglądania aktywnych współpracy oraz akceptacji bądź odrzucania otrzymanych zaproszeń e-mailowych. Podopieczny może zdefiniować jednego ze swoich trenerów jako Głównego. System w pełni wspiera wiele połączeń na obu końcach relacji.

### Integracja API i Aplikacji Mobilnej
Aplikacja mobilna dzieli się na dedykowane karty w zależności od typu konta.
Dostępny jest rozbudowany **Profil Użytkownika**, który wykorzystuje zagnieżdżoną nawigację (Stack Navigator). 
- **Edycja Profilu:** Operuje na komponencie `Snackbar` by płynnie i nienachalnie poinformować użytkownika o sukcesie. Zapis uaktualnia globalny stan sesji (`AuthContext -> updateUser`) zwalniając aplikację z wymuszonego przeładowywania widoku. Płeć, imię i nazwisko pozostają zablokowane biznesowo po rejestracji (ich edycja nie jest możliwa). Zaimplementowano także upload zdjęcia profilowego jako obrazu kodowanego w Base64 (przesyłanego w polu `profilePictureBase64`), który backend dekoduje i zapisuje na serwerze. Użyto `KeyboardAvoidingView`, aby zapewnić pełną widoczność pól nad klawiaturą systemową na obu platformach.
- **Zarządzanie Celami (Mobile):** Użytkownicy mogą przeglądać, dodawać i usuwać swoje cele bezpośrednio z poziomu telefonu. Komunikacja opiera się o endpointy `/api/training-goals` oraz `/api/goal_types`. Wprowadzono estetyczne modale do dodawania celów z szybkimi pickerami w formie przycisków ("pills") oraz obsługę notatek.

## 4. Architektura Frontendowa i Interfejs Użytkownika

Projekt celuje w nowoczesne i czyste podejście do tworzenia UI.

- **Tailwind CSS:** Klasy użytkowe (utility-first) są główną osią stylowania.
- **Globalny motyw formularzy (`tailwind_theme.html.twig`):** 
  - Wdrożono spójny, customowy motyw dla silnika formularzy Symfony. Nadpisuje on standardowy (surowy) wygląd przeglądarkowy.
  - System dba o całkowitą jednolitość estetyczną zwykłych inputów (`form_widget_simple`), etykiet tekstowych (`form_label`) oraz wieloliniowych obszarów (`textarea_widget`).
  - Interfejs korzysta z ukrytych mechanizmów **Alpine.js**, by renderować przyjazne użytkownikowi, własne kontrolki "Select" (dropdown), zdejmując z aplikacji konieczność utrzymywania ociężałych wtyczek w rodzaju Select2 czy React.

## 5. Przydatne Komendy Deweloperskie

Poniżej zestawienie powszechnych poleceń przydatnych do pracy nad projektem lokalnym.

> Uwaga: Podczas pracy nad wyglądem strony (edycja klas Tailwind w plikach `.html.twig` lub w konfiguratorach FormType), należy mieć uruchomiony w tle proces nasłuchujący, który natychmiastowo przebuduje wyjściowy plik CSS.

**Przebudowa CSS w czasie rzeczywistym (Watch Mode):**
```bash
php bin/console tailwind:build --watch
```

**Generowanie jednorazowego, zoptymalizowanego buildu CSS (na potrzeby produkcji):**
```bash
php bin/console tailwind:build
```

**Uruchamianie lub aktualizacja bazy (Migracje):**
*(Jeżeli korzystasz z zewnętrznych środowisk dockerowych, uruchom odpowiednio z poziomu docelowego kontenera PHP np. `docker-compose exec web...`)*
```bash
php bin/console doctrine:migrations:migrate
```

## 6. Architektura API (Wzorzec Service-Repository-Controller)

W celu zapewnienia czytelności i łatwości testowania, API zostało zrefaktoryzowane zgodnie z podziałem odpowiedzialności:

- **Kontrolery (Controllers):** Są maksymalnie "odchudzone" (tzw. "thin controllers"). Odpowiadają wyłącznie za odbieranie żądań HTTP (Request), delegowanie pracy do odpowiednich serwisów oraz zwracanie odpowiedzi HTTP (Response/JsonResponse) z odpowiednimi kodami statusu na podstawie przechwyconych wyjątków.
- **Serwisy (Services):** Przechowują główną logikę biznesową (np. `MeasurementService`, `TrainingGoalService`, `WorkoutService`). Walidują dane wejściowe, zarządzają cyklem życia encji, powiązaniami z innymi obiektami i rzucają wyjątki, gdy coś pójdzie nie tak.
- **Repozytoria (Repositories):** Odpowiadają za pobieranie danych z bazy. Przeniesiono do nich logikę wyszukiwania z uwzględnieniem autoryzacji (np. metody `findUserMeasurement(id, user)`, `findUserGoal(id, user)`), dzięki czemu unika się pobierania encji, do których użytkownik nie ma dostępu.

### Obsługa Błędów i Walidacja (Global Exception Handling)
- Wdrożono własną klasę wyjątków `App\Exception\ValidationException`. Serwisy wykorzystują walidator Symfony i w przypadku naruszenia reguł rzucają właśnie ten wyjątek.
- **Globalne Przechwytywanie (Event Subscriber):** Utworzono klasę `ApiExceptionSubscriber`, która podpięta jest pod `KernelEvents::EXCEPTION`. Mechanizm ten centralnie łapie wszystkie błędy występujące na ścieżkach `/api/*`.
- Dzięki temu kontrolery są w 100% wolne od bloków `try-catch`. Subscriber automatycznie przetwarza zgłaszane przez logikę biznesową wyjątki (`ValidationException`, `InvalidArgumentException`, `AccessDeniedException`, `NotFoundHttpException`, `ConflictHttpException`) i konwertuje je na jednolite, wystandaryzowane odpowiedzi JSON z odpowiednimi kodami HTTP (odpowiednio: `400`, `403`, `404`, `409`).

### Dodatkowe Reguły Biznesowe API
- **Blokada Modyfikacji Zakończonych Treningów:** Trening oznaczony statusem `COMPLETED` staje się całkowicie niemodyfikowalny (tylko do podglądu). Wszelkie operacje modyfikacji:
  - Aktualizacja danych treningu (`PATCH /api/workouts/{id}`),
  - Dodanie ćwiczenia (`POST /api/workouts/{id}/exercises`),
  - Dodanie serii (`POST /api/workouts/exercises/{id}/sets`),
  - Edycja lub usunięcie serii (`PATCH /api/workouts/sets/{id}`),
  kończą się wyjątkiem `\InvalidArgumentException('Nie można modyfikować zakończonego treningu.')` i są zwracane z kodem `400 Bad Request`. Zakończony trening nie podlega również procedurze usuwania pustych serii (`cleanupEmptySets`).
- **Pomiary:** Użytkownik nie ma możliwości edytowania wprowadzonych pomiarów starszych niż 7 dni. Zmiana takiego pomiaru kończy się wyjątkiem, który obsługiwany jest przez globalny Subscriber (`400 Bad Request`).
- **Baza Ćwiczeń i Wyszukiwanie Globalne (`GET /api/exercises`):**
  - Obsługuje parametry `search` (lub `q`), `page` (domyślnie 1) oraz `limit` (domyślnie 20).
  - Wyszukuje ćwiczenia w całej bazie danych po fragmencie nazwy.
  - **Sortowanie:** w pierwszej kolejności malejąco według **popularności w planach treningowych użytkowników** (liczba wystąpień w `WorkoutExercise`), a w drugiej kolejności rosnąco **alfabetycznie** po nazwie ćwiczenia.
  - **Prezentacja Multimediów (GIFy ćwiczeń):** Obiekt ćwiczenia zwraca pole `gifUrl` (relatywna ścieżka do `/uploads/exercise-gifs/...` lub zewnętrzny URL). Aplikacja mobilna (poprzez helper `getMediaUrl`) oraz interfejs webowy renderują miniatury i animacje GIF przy każdym ćwiczeniu (w liście bazy ćwiczeń, widoku wyboru ćwiczeń do treningu oraz podczas aktywnego treningu), a w przypadku braku GIFa wyświetlają estetyczny placeholder.
  - **Szczegóły Ćwiczenia (`GET /api/exercises/{id}`):**
    - Zwraca pełny zestaw danych pojedynczego ćwiczenia: podstawowe informacje (`id`, `name`, `difficulty`, `type`, `gifUrl`, `description`), listę zaangażowanych partii mięśniowych (`muscles`: `id`, `name`, `bodyPart`, `activationLevel`, `activationLabel`) oraz wspierane cele treningowe (`supportedGoals`: `id`, `name`, `label`).
    - W przypadku nieznalezienia ćwiczenia zwraca status `404 Not Found`.
  - **Historia Wykonania Ćwiczenia (`GET /api/exercises/{id}/last-history`):**
    - Zwraca dane z ostatniego ukończonego treningu (`COMPLETED`) zalogowanego użytkownika, w którym wykonywał to ćwiczenie (`hasHistory: true`, `workoutDate`, oraz tablica `sets` z wartościami `setNumber`, `reps`, `weight`, `tempo`, `isDropSet`).
    - Jeżeli użytkownik jeszcze nigdy nie ukończył tego ćwiczenia w treningu, endpoint zwraca `hasHistory: false` oraz domyślne parametry: 3 serie po 8 powtórzeń z wartością `weight: null` (dla której aplikacja mobilna prezentuje placeholder `"0"`).
  - **Tworzenie Treningu ze Wstępnymi Ćwiczeniami (`POST /api/workouts`):**
    - Opcjonalne pole `exercises` w ciele żądania JSON pozwala na zdefiniowanie ćwiczeń i ich serii od razu podczas tworzenia nowego treningu (np. przy tworzeniu treningu spontanicznego).
    - `WorkoutService` tworzy i wiąże encje `WorkoutExercise` oraz `WorkoutExerciseSet` w jednej atomowej transakcji, zwracając obiekt treningu w grupach `['workout:read', 'workout:read:full']`.
  - **Aplikacja Mobilna (Karta Pojedynczego Ćwiczenia):** Dedykowany ekran `/workouts/exercise/[id]` otwierany po kliknięciu w dowolną pozycję na liście ćwiczeń. Wyświetla duży, czytelny podgląd animacji GIF, szczegółowy opis techniki wykonania, kafelki partii mięśniowych z kolorystycznym oznaczeniem stopnia aktywacji (Wysoki/Średni/Niski) oraz pigułki wspieranych celów treningowych.
  - **Aplikacja Mobilna (Baza ćwiczeń & Wybór ćwiczeń):** Wykorzystuje mechanizm debouncingu (300ms) w polu wyszukiwania oraz **Lazy Loading (infinite scroll)** poprzez zdarzenie `onEndReached` w `FlatList`, dociągając kolejne porcje po 20 ćwiczeń w trakcie przewijania listy w dół.
  - **Inteligentna i Błyskawiczna Wyszukiwarka Ćwiczeń (Automatyczny `normalizedName` + Tokenizacja + Polski Stemmer):**
    - **Poprawa tłumaczeń ćwiczeń (migracja `Version20261020154800`):** Skorygowano ćwiczenie ID 523 (błędnie przetłumaczone przez translator jako *„Muchówka z ciężarkiem na haczyku”*) na kanoniczną i branżową nazwę: *„Rozpiętki na maszynie siedząc (Butterfly / Pec Deck)”* wraz z właściwym indeksem `normalized_name`.
    - **Automatyczna kolumna `normalizedName` (`exercises.normalized_name`):** Wdrożono migrację `DoctrineMigrations\Version20261020151500`, która dodaje kolumnę `normalized_name` wraz z indeksem bazy danych (`idx_exercises_normalized_name`) oraz wstępnie uzupełnia istniejące rekordy. Wartość jest w 100% automatycznie generowana przy tworzeniu i aktualizacji encji przez Doctrine Lifecycle Callbacks (`#[ORM\PrePersist]`, `#[ORM\PreUpdate]`) oraz metodę `setName()`, usuwając polskie znaki diakrytyczne i sprowadzając tekst do małych liter ASCII.
    - **Ultra-szybkie zapytanie indeksowane:** Wyszukiwarka `ExercisesRepository::searchExercises()` odpytuje bezpośrednio `e.normalizedName LIKE :stem`, eliminując kosztowne wywołania funkcji transliteracji w locie dla każdego rekordu.
    - **Tokenizacja wielosłowowa:** Zapytanie jest dzielone na słowa kluczowe z automatycznym filtrowaniem spójników i przyimków (stop-words: *w, z, na, do, ze, za, po, od, dla, pod, nad, przy*).
    - **Stemming języka polskiego:** Sprowadza odmienione formy rzeczowników i przymiotników do ich rdzenia (np. *hantlami / hantli / hantle* $\rightarrow$ `hantl`, *wyciskanie / wyciskaniem* $\rightarrow$ `wycisk`, *sztangą / sztangi* $\rightarrow$ `sztang`, *przysiady / przysiadów* $\rightarrow$ `przysiad`), uwzględniając oboczności miejscownika (*ławce / lawce* $\rightarrow$ `lawk` / `lawc`, *sztandze / sztanga* $\rightarrow$ `sztang` / `sztandz`, *drążek / drazek* $\rightarrow$ `drazk`).
    - **Optymalizacja Frontendu Mobilnego:** Wyszukiwarka (`ExerciseAutocomplete.tsx`, `exercises.tsx`, `ExercisePickerModal.tsx`) posiada debounce zwiększony do 400ms, wymóg minimum 3 znaków do rozpoczęcia wyszukiwania oraz `AbortController` anulujący wiszące zapytania sieciowe przy każdym wciśnięciu klawisza. Dodatkowo wyeliminowano race condition między początkowym zapytaniem (`init`), a zdarzeniem `onEndReached` w `FlatList`, uniemożliwiając anulowanie wyszukiwania przez automatyczną paginację pustych stron i zapobiegając pozostawaniu starych wyników na ekranie.
    - **Trafność (Relevance):** Wyniki zawierające dokładne dopasowanie całej frazy (Exact Match) są promowane na samą górę listy (`CASE WHEN e.normalizedName LIKE :exactQuery THEN 1 ELSE 0 END`), z zachowaniem kolejności po popularności ćwiczeń i alfabecie. Dzięki temu zapytanie *„wyciskanie na lawce”* bez problemu odnajduje na 1. miejscu *„Wyciskanie sztangi na ławce poziomej”*.
  - **Aplikacja Mobilna (Prowadzenie za Rękę podczas Treningu `/workouts/active`):**
    - **Karta Aktywnej Serii (`ActiveSetGuideCard`):** Interfejs wyraźnie instruuje użytkownika o aktualnie wykonywanej serii (np. *"Teraz robimy: Serię 1"*), prezentując duże kafelki z docelową liczbą powtórzeń i ciężarem oraz dedykowany przycisk **"Zakończ serię"**.
    - **Automatyczny Timer Przerwy (`RestTimerOverlay`):** Zakończenie serii automatycznie uruchamia odliczanie przerwy (z opcją -30s / +30s / Pomiń) i wyświetla zapowiedź kolejnej serii do wykonania. Podczas trwania przerwy przycisk zakończenia kolejnej serii jest zablokowany (stan `Trwa przerwa (odpocznij)`), dopóki licznik nie dobiegnie końca lub użytkownik nie kliknie "Pomiń".
    - **Szybka Edycja Wykonania (`EditSetModal`):** Użytkownik może w każdej chwili wyedytować faktycznie zrobione powtórzenia i ciężar za pomocą intuicyjnego modalu ze skrótami (+/-) lub bezpośredniego wpisywania, a także dodać kolejne serie do ćwiczenia.
    - **Pasek Postępu Serii (`SetsList`):** Górne pigułki statusu (np. `S1 ✔`, `S2 ⚡`, `S3`) oraz lista wszystkich serii pozwalają łatwo podejrzeć i zmienić dowolną serię.
    - **Wymuszenie Kolejności Wykonywania Serii:** Zablokowano możliwość oznaczenia serii jako wykonanej nie po kolei. Kolejna seria (np. Seria 3) jest zablokowana ikoną kłódki i nie może zostać ukończona, dopóki wszystkie poprzedzające ją serie (Seria 1, Seria 2) nie zostaną oznaczone jako wykonane.

### Architektura Mobilnego Design Systemu (Unifikacja UI)
Zgodnie z zasadą DRY i profesjonalnym wzorcem Design Systemu, wyeliminowano powielanie lokalnych styli przycisków, odznak i plakietek w komponentach mobilnych:
- **`CustomButton` (`mobile/src/components/ui/CustomButton.tsx`):**
  - **Rozmiary:** `sm` (kompaktowy do kart/wierszy), `md` (standardowy modalowy/nawigacyjny), `lg` (duży formularzowy, domyślny).
  - **Warianty:** `primary` (brandowy niebieski `#2563EB`), `secondary` (`#334155`), `outline` (ramka), `danger` (czerwony ostrzegawczy), `ghost` (przezroczysty z hover/press), `glass` (półprzezroczysty kafelkowy).
  - **Wsparcie:** `isLoading` z `ActivityIndicator`, `disabled`, `icon`, `iconPosition` ('left' | 'right') oraz opcjonalne `fullWidth`.
- **`Badge` (`mobile/src/components/ui/Badge.tsx`):**
  - **Warianty semantyczne:** `success` (zielony), `info` (niebieski), `warning` (bursztynowy), `danger` (czerwony), `purple` (fioletowy), `neutral` (szary).
  - **Rozmiary:** `sm` (subtelne etykiety), `md` (nagłówki kart).
  - **Wsparcie:** ikony, kropki statusowe, spójne zaokrąglenia i typografia.
- **Wykonana refaktoryzacja i czyszczenie:**
  - `PlanCard`, `PlanDayCard`, `EditDayModal`, `AddDayModal`, `WorkoutListCard`, `HistoryWorkoutCard`, `ConnectionCard`, `GoalCard`, `ExerciseListItem`, `WorkoutExerciseCard`, `TemplateExerciseItem`, `ExercisePickerModal`, `WorkoutHistoryPickerModal` oraz ekrany w `app/(app)/` (`plans/index.tsx`, `plans/[id].tsx`, `workouts/index.tsx`, `workouts/templates/new.tsx`, `workouts/templates/[id].tsx`) zostały w 100% przekształcone do korzystania z `CustomButton` i `Badge`.
  - Usunięto wszystkie martwe style (np. `addDayButton`, `actionPill`, `difficultyBadge`, `levelBadge`, `activeBadge`, `statusBadge`, `planActionRow`, `newButton`) oraz nieużywane importy.

### Historia Treningów (`/workouts/index.tsx`)
- Zakładka treningów prezentuje **wyłącznie ukończone sesje historyczne** (`COMPLETED`).
- Zintegrowano sumaryczny pasek statystyk (łączna liczba zrealizowanych sesji, łączny czas treningów w godzinach, łączny zsumowany tonaż w kg).
- Dodano wyszukiwarkę treningów oraz filtry chipowe: *Wszystkie*, *Z planu*, *Spontaniczne*.
- Karta `HistoryWorkoutCard` prezentuje pełny zagnieżdżony podgląd sesji: nazwę planu (jeśli trening pochodzi z planu), datę, czas trwania, tonaż, listę wykonanych ćwiczeń z dokładną rozpiską serii (ciężar, powtórzenia, status wykonania, drop-sety), maksymalny ciężar (`Max: X kg`), notatki oraz opcję szybkiego zapisu jako stały szablon.

### Dolna Nawigacja i Zarządzanie Stosem (`CustomTabBar`)
- **Architektura Zakładek (Bottom Tabs):** Wdrożono inteligentne zarządzanie stosami (`Stack`) wewnątrz zakładek aplikacji mobilnej (`index`, `workouts`, `plans`, `trainers`, `trainees`, `profile`).
- **Reset Stosu do Widoku Głównego (`popToTop` & `screen: 'index'`):**
  - Kliknięcie ikony zakładki (np. hantla `workouts`) z poziomu innej zakładki zawsze kieruje użytkownika bezpośrednio do widoku głównego (`screen: 'index'`) za pomocą `navigation.navigate(route.name, { screen: 'index' })` oraz `StackActions.popToTop()`, dzięki czemu użytkownik trafia zawsze do Historii Treningów, a nie do wcześniej otwartych podstron (np. tworzenia szablonu).
  - Ponowne kliknięcie w już aktywną zakładkę (`isFocused === true`) wywołuje `StackActions.popToTop()`, natychmiast resetując zagłębiony stos podstron i przywracając użytkownika do ekranu początkowego danej sekcji.

### Komendy CLI (Tłumaczenie i Zarządzanie Danymi)
- **`php bin/console app:translate-exercises`**: Tłumaczy nazwy oraz opisy ćwiczeń na język polski za pomocą DeepL API.

## 7. CI/CD i Wielo-repozytoryjna Architektura

Projekt podzielony jest na niezależne repozytoria (Polyrepo):
- **`FitTracker`** – backend API (Symfony 7.4, API Platform, FrankenPHP + PHP 8.4 Alpine, PostgreSQL 16, PHPUnit 12.5),
- **`Fittracker-mobile`** – aplikacja mobilna (React Native / Expo).

### Wieloetapowy Dockerfile (`Dockerfile` Multi-stage) i Migracja Bazowa (`Baseline`)
- **Migracje Doctrine (`migrations/Version20261207111347.php`):** Spłaszczono historyczne migracje (*Migration Squash / Rollup*) do jednej czystej migracji bazowej wygenerowanej przez `doctrine:migrations:diff --from-empty-schema`, uzupełnionej o idempotentne zasilenie słownika `goal_type` (`ON CONFLICT (name) DO NOTHING`) oraz indeks `#[ORM\Index(name: 'idx_exercises_normalized_name', columns: ['normalized_name'])]` na encji `Exercises`.
- **Wieloetapowy `Dockerfile`** oparty na `dunglas/frankenphp:1-php8.4-alpine`:
  - **`dev`** – wykorzystywany lokalnie w `docker-compose.yml` z mapowaniem katalogu roboczego `./src:/app`,
  - **`prod`** – samowystarczalny artefakt wdrożeniowy z zależnościami produkcyjnymi (`--no-dev`), zoptymalizowanym autoloaderem oraz zbudowanymi zasobami `importmap`, Tailwind CSS v4 i Symfony AssetMapper.

### Pipeline Backend CI/CD (`.github/workflows/ci.yml`)
1. **Job `test` (`PHPUnit Tests` – uruchamiany na `push` i `pull_request` dla `main` oraz `develop`):**
   - Stawia kontener serwisowy `postgres:16` z healthcheckiem `pg_isready`,
   - Konfiguruje środowisko `PHP 8.4` z rozszerzeniami `pdo_pgsql`, `zip`, `intl`,
   - Instaluje zależności Composera oraz generuje tymczasową parę kluczy RSA dla `LexikJWTAuthenticationBundle`,
   - Tworzy bazę testową od zera przez prawdziwe migracje (`doctrine:database:create --env=test --if-not-exists` + `doctrine:migrations:migrate --env=test --no-interaction`) oraz weryfikuje pełną spójność encji z bazą (`doctrine:schema:validate --env=test`),
   - Buduje zasoby stylów Tailwind CSS v4 (`php bin/console tailwind:build`) i uruchamia pełną suitę `vendor/bin/phpunit`,
   - Eksportuje specyfikację kontraktu `openapi.json` (`api:openapi:export`) i publikuje ją jako artefakt GitHub Actions (`openapi-spec`).
2. **Job `build-and-push` (`Build & Push Docker Image` – wyłącznie po udanym `test` na gałęzi `main`):**
   - Loguje się do GitHub Container Registry (`ghcr.io`) przy użyciu `GITHUB_TOKEN` (`packages: write`),
   - Buduje etap `prod` i publikuje obraz z tagami `:latest` oraz `:${{ github.sha }}`.
3. **Job `notify-clients` (`Trigger Mobile CI` – po publikacji obrazu na `main`):**
   - Wysyła zdarzenie `repository_dispatch` (`event_type: api-updated` z `api_sha`) do repozytorium `Fittracker-mobile` z użyciem Fine-grained PAT (`CROSS_REPO_TOKEN`).

### Pipeline'y Mobile CI (`Fittracker-mobile/.github/workflows/`)
- **`ci.yml` (`Mobile CI`):** przy każdym `push` i `pull_request` do `main`/`develop` konfiguruje `Node.js 20` z cache `npm`, wykonuje `npm ci`, generuje definicje typów Expo (`npx expo customize tsconfig.json`) i weryfikuje typy (`npx tsc --noEmit`).
- **`api-sync.yml` (`API Contract Sync`):** nasłuchuje na sygnał `repository_dispatch` (`api-updated`) z backendu oraz umożliwia ręczne wywołanie (`workflow_dispatch`), weryfikując kompatybilność klienta mobilnego po wdrożeniu nowej wersji API.
