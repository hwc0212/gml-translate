<?php
?><!doctype html><html <?php language_attributes();?>><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><?php wp_head();?></head><body <?php body_class();?>>
<nav><?php wp_nav_menu(['theme_location'=>'primary','fallback_cb'=>false]);echo do_shortcode('[gml_language_switcher]');?></nav>
<main><?php if(is_404()):?><h1>Synthetic route not found</h1>
<?php elseif(is_home()):?><h1>Synthetic engineering blog</h1>
<?php while(have_posts()):the_post();?><article data-item="<?php the_ID();?>"><h2><?php the_title();?></h2><?php the_content();?></article><?php endwhile;?>
<?php else:?>
<?php if(is_archive()):?><h1><?php post_type_archive_title();single_term_title();?></h1><?php endif;?>
<?php while(have_posts()):the_post();?><article data-item="<?php the_ID();?>"><h1><?php the_title();?></h1><?php the_content();?></article><?php endwhile;?>
<?php endif;?></main><a href="/quote/" class="test-inquiry">Synthetic inquiry</a><footer><?php wp_footer();?></footer></body></html>
