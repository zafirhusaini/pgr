<?php
namespace App\Controllers;

class Guide extends Site
{
    public const PAGES = [
        'how-it-works'=>'How it works', 'about'=>'About PeakGear Rent', 'contact'=>'Contact',
        'faq'=>'Frequently asked questions', 'rental-policy'=>'Rental policy',
        'privacy'=>'Privacy policy', 'terms'=>'Terms & conditions',
    ];

    public function show(string $slug)
    {
        $email = filter_var(env('contact.email', ''), FILTER_VALIDATE_EMAIL);
        return $this->page(self::PAGES[$slug], 'guide', compact('slug','email'));
    }
}
