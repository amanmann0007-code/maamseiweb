<?php
// Public location details are maintained in Admin → Institute details.
function local_city(): string {
    return trim(setting('city')) ?: 'Banga';
}

function local_region(): string {
    return trim(setting('region')) ?: 'Punjab';
}

function local_address(): string {
    return trim(setting('address')) ?: 'Near Baba Gola Park, Masanda Patti, Banga, Punjab 144505';
}

function local_opening_hours(): string {
    return 'Monday–Saturday, 10:00 am–5:00 pm (IST)';
}

function local_service_areas(): array {
    return ['Banga','Nawanshahr','Phagwara','Behram','Mukandpur','Garhshankar'];
}

function local_place(): string {
    return local_city().', '.local_region();
}

function local_postal_address(): array {
    $street=local_address();
    // The address field may already contain the city, state and PIN.
    $suffix='~[,\s]+'.preg_quote(local_city(),'~').'(?:[,\s]+'.preg_quote(local_region(),'~').')?(?:[,\s]+\d{6})?\s*$~iu';
    $street=trim(preg_replace($suffix,'',$street), " ,");
    $address=['@type'=>'PostalAddress','streetAddress'=>$street,'addressLocality'=>local_city(),'addressRegion'=>local_region()];
    if($pin=trim(setting('postal_code'))) $address['postalCode']=$pin;
    if($country=trim(setting('country'))) $address['addressCountry']=$country;
    return $address;
}

function local_home_section(): void { ?>
 <section class="section local-section" aria-labelledby="local-heading">
  <div class="container">
  <div class="section-heading reveal"><div><span class="eyebrow">MAAN IN <?=e(strtoupper(local_city()))?></span><h2 id="local-heading">Computer courses in <em><?=e(local_city())?>.</em></h2></div><p>Explore practical learning options at our <?=e(local_place())?> institute and get in touch about your preferred course.</p></div>
   <div class="local-grid">
    <div class="local-panel reveal"><h3>Find a course</h3><p>Compare the syllabus, learning level and practical outcomes before enquiring.</p>
     <ul class="local-course-links">
     <?php $wanted=['diploma-in-computer-applications-dca','advanced-diploma-in-computer-applications-adca','computer-fundamentals','advanced-excel','tallyprime-computerised-accounting']; $available=array_column(course_list(),null,'slug'); foreach($wanted as $slug): if(!isset($available[$slug])) continue; ?>
      <li><a href="/courses/<?=e($slug)?>"><?=e($available[$slug]['title'])?> <span aria-hidden="true">→</span></a></li>
     <?php endforeach; ?>
     </ul><a class="text-link" href="/courses">Browse all courses</a>
    </div>
    <div class="local-panel reveal"><span class="eyebrow">VISIT OR CONTACT</span><h3>Find MAAN in <?=e(local_city())?></h3>
     <address><?=e(local_address())?></address>
     <p>Opening hours: <?=e(local_opening_hours())?>. Contact our team to confirm batch availability.</p>
     <div class="actions">
      <a class="button" href="<?=e(maps_directions_url())?>" target="_blank" rel="noopener noreferrer">Get directions <span aria-hidden="true">↗</span></a>
      <?php if($phone=setting('phone')): ?><a class="button button-outline" href="tel:<?=e('+'.contact_digits())?>">Call <?=e($phone)?></a><?php endif; ?>
     </div>
     <p class="local-links"><a class="text-link" href="/contact">Contact and visit details</a><?php if($profile=google_profile_url()): ?> <a class="text-link" href="<?=e($profile)?>" target="_blank" rel="noopener noreferrer">Google Business Profile</a><?php endif; ?></p>
    </div>
   </div>
  </div>
 </section>
<?php }

function local_course_section(array $course): void {
    $related=query('SELECT slug,title FROM mmsei_courses WHERE visible=1 AND category=? AND slug<>? ORDER BY sort_order,id LIMIT 3',[$course['category'],$course['slug']])->fetchAll();
    ?>
 <section class="container section local-course-section" aria-labelledby="local-course-heading">
  <div class="local-panel reveal"><span class="eyebrow">LOCAL COURSE ENQUIRIES</span>
   <h2 id="local-course-heading"><?=e($course['title'])?> in <?=e(local_city())?></h2>
   <p>Enquire with MAAN Multi Skill Education Institute about this course, current batches, fees and learning options. Our institute is at <?=e(local_address())?>.</p>
   <div class="actions"><a class="button" href="/contact#course-<?=e(slug($course['title']))?>">Enquire about this course</a><a class="text-link" href="<?=e(maps_directions_url())?>" target="_blank" rel="noopener noreferrer">Get directions</a></div>
   <?php if($related): ?><h3>Related courses at MAAN</h3><ul class="local-course-links"><?php foreach($related as $item): ?><li><a href="/courses/<?=e($item['slug'])?>"><?=e($item['title'])?> <span aria-hidden="true">→</span></a></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
 </section>
<?php }
