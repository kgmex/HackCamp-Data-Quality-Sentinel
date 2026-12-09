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


                <h1>Welcome back.</h1>

                <p class="signature-subtitle">
                    Sign in to access your data workspace.
                </p>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-error" role="alert">
                        <?= e ($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="/login" class="form-stack">
                    <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">

                    <label for="username">Username</label>

                    <input id="username"
                           name="username"
                           type="text"
                           placeholder="Enter your username"
                           autocomplete="username"
                           required>


                    <label for="password">Password</label>

                    <input id="password"
                           name="password"
                           type="password"
                           placeholder="Enter your password"
                           autocomplete="current-password"
                           required>


                    <button type="submit"
                            class="btn btn-primary btn-block">
                        Sign in
                        <span aria-hidden="true">&rarr;</span>
                    </button>

                </form>

                <p class="auth-switch">
                Dont have an account?
                    <a href="/register">Sign up</a>
                </p>

                <div class="signature-security">
                    Your private data workspace
                </div>

            </div>

    </section>

</div>
