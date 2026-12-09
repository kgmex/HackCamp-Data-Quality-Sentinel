<div class="signature-login">

    <section class="signature-auth">

        <div class="signature-auth-content">

            <div class="signature-logo" aria-hidden="true">
                <svg viewBox="0 0 100 120" fill="none">
                    <path d="M15 5H60L85 30V115H15Z"
                          fill="#17243a"
                          stroke="#a78bfa"
                          stroke-width="2"/>

                    <path d="M60 5V30H85"
                          stroke="#a78bfa"
                          stroke-width="2"/>

                    <path d="M27 45H73M27 57H73M27 69H73M27 81H73
                             M42 45V81M57 45V81"
                          stroke="#67e8f9"
                          stroke-width="1.5"/>

                    <text x="50" y="103"
                          text-anchor="middle"
                          fill="#c4b5fd"
                          font-size="12">CSV</text>
                </svg>
            </div>

            <h1>Create account.</h1>

            <p class="signature-subtitle">
                Choose a username and password to get started.
            </p>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="/register" class="form-stack">
              <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">

                <label for="username">Username</label>

                <input type="text"
                       id="username"
                       name="username"
                       placeholder="Enter your username"
                       minlength="3"
                       maxlength="30"
                       autocomplete="username"
                       required>

                <label for="password">Password</label>

                <input type="password"
                       id="password"
                       name="password"
                       placeholder="Enter your password"
                       minlength="8"
                       autocomplete="new-password"
                       required>

                <label for="confirm_password">Confirm Password</label>

                <input type="password"
                       id="confirm_password"
                       name="confirm_password"
                       placeholder="Confirm your password"
                       minlength="8"
                       autocomplete="new-password"
                       required>

                <button type="submit"
                        class="btn btn-primary btn-block">
                    Create account
                    <span aria-hidden="true">&rarr;</span>
                </button>

            </form>

            <p class="auth-switch">
                Already have an account?
                <a href="/login">Log in</a>
            </p>

            <div class="signature-security">
                Your private data workspace
            </div>

        </div>

    </section>

</div>
