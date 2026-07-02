<?php defined('ABSPATH') || exit; ?>
<div id="header" style="width: 680px; padding: 0px; margin: 0 auto 10px; text-align: left;">
  <h1 style="font-size: 30px; margin-bottom: 0;"><?php esc_html_e('New Content Available', 'memberpress-courses-drip-notifications'); ?></h1>
</div>
<div id="body" style="width: 600px; background: white; padding: 40px; margin: 0 auto; text-align: left;">
  <p><?php echo wp_kses_post('Hello <strong>{$user_full_name}</strong>,'); ?></p>
  <p><?php echo wp_kses_post('A new {$drip_item_type} is now available in <strong>{$course_name}</strong>.'); ?></p>
  <div style="margin: 10px 0 20px 0;">
    <div style="margin: 5px 0;">• <?php echo wp_kses_post('<strong>{$drip_item_type}:</strong> <a href="{$drip_item_url}">{$drip_item_name}</a>'); ?></div>
    <div style="margin: 5px 0;">• <?php echo wp_kses_post('<strong>Available since:</strong> {$drip_available_date}'); ?></div>
  </div>
  <p><?php echo wp_kses_post('Pick up where you left off: <a href="{$course_url}">{$course_name}</a>'); ?></p>
  <p><?php echo wp_kses_post('Regards, <br/> The <strong>{$blog_name}</strong> Team'); ?></p>
</div>
