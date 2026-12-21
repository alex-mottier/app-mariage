<?php

declare(strict_types=1);

pest()->group('front');

/*
 * Le site invité aura son propre thème (choisi par les mariés), indépendant de celui du back-office : les composants de
 * rendu des blocs n'emploient que des variables CSS (jetons Tailwind `bg-background`, `text-muted-foreground`, `rounded-md`…),
 * jamais une couleur, une police ou un arrondi en dur.
 */
it('hard-codes no colour, font or radius in the guest block views', function (): void {
    $files = glob(resource_path('js/blocks/views/*.tsx')) ?: [];
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $code = (string) file_get_contents($file);

        expect($code)
            ->not->toMatch('/#[0-9a-fA-F]{3,8}\b|\b(rgb|rgba|hsl|hsla|oklch)\(/', "{$file}: colour literal")
            ->not->toMatch('/style=\{|font-family|font-\[|rounded-\[|(bg|text|border|ring|fill|stroke)-(\[|(red|blue|green|gray|slate|zinc|neutral|stone|amber|rose|pink|black|white)\b)/', "{$file}: hard-coded style");
    }
});
