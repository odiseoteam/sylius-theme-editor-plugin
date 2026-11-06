
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `odiseo_theme_editor_section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `odiseo_theme_editor_section` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stage` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hook_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `priority` int DEFAULT NULL,
  `disabled` tinyint(1) NOT NULL DEFAULT '0',
  `settings` json DEFAULT NULL,
  `props` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `odiseo_theme_editor_section_unique` (`stage`,`hook_name`,`name`)
) ENGINE=InnoDB AUTO_INCREMENT=414 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `odiseo_theme_editor_section` WRITE;
/*!40000 ALTER TABLE `odiseo_theme_editor_section` DISABLE KEYS */;
INSERT INTO `odiseo_theme_editor_section` VALUES (5,'live','sylius_shop.product.show.content','warranty','text',150,0,'{\"body\": \"Todos los productos tienen garantia oficial.\", \"title\": \"Garantia de 2 anios\"}',NULL),(260,'live','sylius_shop.homepage.index','banner',NULL,50,0,NULL,NULL),(261,'live','sylius_shop.homepage.index','custom_mw0rc1oftdua','text',10,0,'{\"body\": \"All of our clothes are made in Argentina\", \"title\": \"Built with ❤️ in Argentina\"}',NULL),(262,'live','sylius_shop.homepage.index','custom_mw0rhu7vvuw4','text',60,0,'{\"body\": \"Bienvenidosss dasd asdas ds\", \"title\": \"Bienvenido\"}',NULL),(263,'live','sylius_shop.homepage.index','latest_deals',NULL,30,0,'{\"title\": \"Ofertas de noviembre\"}','{\"limit\": 2}'),(264,'live','sylius_shop.homepage.index','latest_products',NULL,40,0,NULL,'{\"limit\": 3}'),(265,'live','sylius_shop.homepage.index','new_collection',NULL,20,1,NULL,NULL),(271,'draft','sylius_shop.product.show.content','header',NULL,40,0,NULL,NULL),(272,'draft','sylius_shop.product.show.content','warranty','text',30,0,'{\"body\": \"Todos los productos tienen garantia oficial.\", \"title\": \"Garantia de 2 anios\"}',NULL),(273,'draft','sylius_shop.product.show.content','info',NULL,20,0,NULL,NULL),(274,'draft','sylius_shop.product.show.content','product_listing',NULL,10,0,NULL,NULL),(407,'draft','sylius_shop.homepage.index','banner',NULL,70,0,NULL,NULL),(408,'draft','sylius_shop.homepage.index','custom_mw0rhu7vvuw4','text',60,0,'{\"body\": \"Bienvenidosss dasd asdas ds\", \"title\": \"Bienvenido\"}',NULL),(409,'draft','sylius_shop.homepage.index','latest_products',NULL,50,0,'{\"title\": \"Nuestros mejores productos\"}','{\"limit\": 4}'),(410,'draft','sylius_shop.homepage.index','custom_mw0rc1oftdua','text',40,0,'{\"body\": \"All of our clothes are made in Argentina\", \"title\": \"Built with ❤️ in Argentina\"}',NULL),(411,'draft','sylius_shop.homepage.index','custom_mw0ykfe6u45h','text',30,0,'{\"body\": \"Escribí el contenido de la sección.\\n\\n<h1>Test</h1>\", \"title\": \"Nuevo contenido\"}',NULL),(412,'draft','sylius_shop.homepage.index','latest_deals',NULL,20,0,'{\"title\": \"Ofertas de noviembre\"}','{\"limit\": 2}'),(413,'draft','sylius_shop.homepage.index','new_collection',NULL,10,0,NULL,NULL);
/*!40000 ALTER TABLE `odiseo_theme_editor_section` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

